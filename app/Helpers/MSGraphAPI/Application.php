<?php

namespace App\Helpers\MSGraphAPI;

use App\Models\User as AppUser;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class Application
{
    protected string $mailProperty;
    private string $allUserProperties;

    public function __construct()
    {
        $extensionAppId = Str::remove('-', (string) config('services.azure.extension_app_id'));
        $this->mailProperty = 'extension_' . $extensionAppId . '_mail';
        $this->allUserProperties = 'id,displayName,surname,givenName,userPrincipalName,mail,' . $this->mailProperty;
    }

    public function getToken(): ?string
    {
        return $this->_token();
    }

    private function _token(): ?string
    {
        return Cache::remember('msgraph.application_access_token', 3000, function () {
            $client = new HttpClient(['connect_timeout' => 5, 'timeout' => 15]);
            $url = 'https://login.microsoftonline.com/' . config('services.azure.tenant') . '/oauth2/v2.0/token';

            $response = $client->post($url, [
                'form_params' => [
                    'client_id' => config('services.azure.client_id'),
                    'client_secret' => config('services.azure.client_secret'),
                    'scope' => 'https://graph.microsoft.com/.default',
                    'grant_type' => 'client_credentials',
                ],
            ]);

            $token = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $accessToken = $token['access_token'] ?? null;

            if (!is_string($accessToken) || $accessToken === '') {
                return null;
            }

            $expiresIn = max(60, (int) ($token['expires_in'] ?? 3600) - 300);
            Cache::put('msgraph.application_access_token', $accessToken, $expiresIn);

            return $accessToken;
        });
    }

    private function graph(): ?GraphClient
    {
        $token = $this->getToken();

        return $token ? new GraphClient($token) : null;
    }

    public function getUsers($topN = null, $searchProperty = null, $searchValue = null, $checkAdmin = false)
    {
        if (in_array($searchProperty, ['id', 'email'], true) &&
            ($searchValue === null || trim((string) $searchValue) === '')) {
            return collect();
        }

        $graph = $this->graph();

        if (!$graph) {
            return collect();
        }

        $query = [
            '$count' => 'true',
            '$select' => $this->allUserProperties,
        ];
        $headers = ['ConsistencyLevel' => 'eventual'];

        if ($topN !== null) {
            $query['$top'] = max(1, (int) $topN);
        }

        switch ($searchProperty) {
            case 'id':
                if (!is_string($searchValue) || !Str::isUuid($searchValue)) {
                    return collect();
                }

                $query['$filter'] = "id eq '" . $searchValue . "'";
                break;

            case 'email':
                $escapedValue = str_replace("'", "''", (string) $searchValue);
                $query['$filter'] = $this->mailProperty . " eq '" . $escapedValue . "'";
                break;

            default:
                if ($searchProperty && $searchValue !== null) {
                    $escapedValue = str_replace('"', '\\"', (string) $searchValue);
                    $query['$search'] = '"' . $searchProperty . ':' . $escapedValue . '"';
                }
                break;
        }

        $userData = $graph->getCollection('/users', $query, $headers, $topN === null);
        $users = collect($userData)->map(fn (array $user) => $this->cleanUserObject($user));

        if ($checkAdmin) {
            $users = $users->map(function ($user) {
                $roles = $this->getAssignedRoles($user->id);
                $user->mensa_admin = (bool) ($roles['isAdmin'] ?? false);

                return $user;
            });
        }

        $appUserIds = $this->getAllAppUsers();

        return $users->whereIn('id', $appUserIds)->values();
    }

    private function getAzureInfoBy($field, $value)
    {
        return $this->getUsers(null, $field, $value, false)->first();
    }

    public function searchAzureUsers($name)
    {
        $name = trim((string) $name);

        if ($name === '' || !preg_match('/^[\p{L}\p{N} ._\'-]+$/u', $name)) {
            return collect();
        }

        return $this->getUsers(50, 'displayName', $name, false)
            ->filter(fn ($user) => !empty($user->id) && !empty($user->name))
            ->map(fn ($user) => ['id' => $user->id, 'name' => $user->name])
            ->values();
    }

    public function saveAzureUser($user)
    {
        if (empty($user->id) || empty($user->name)) {
            return null;
        }

        $dbUser = AppUser::firstOrNew(['id' => $user->id]);
        $dbUser->name = $user->name;
        $dbUser->email = $user->email;

        $roles = $this->getAssignedRoles($user->id);
        $dbUser->mensa_admin = (bool) ($roles['isAdmin'] ?? false);
        $dbUser->save();

        return $dbUser;
    }

    public function getAzureUserBy($field, $value)
    {
        $azureInfo = $this->getAzureInfoBy($field, $value);

        return $azureInfo === null ? null : $this->saveAzureUser($azureInfo);
    }

    public function getAllAppUsers(): array
    {
        $graph = $this->graph();

        if (!$graph) {
            return [];
        }

        $servicePrincipalId = config('services.azure.serviceprincipal_id');
        if (!is_string($servicePrincipalId) || $servicePrincipalId === '') {
            return [];
        }

        $assignments = $this->getAppRoleAssignedTo($graph, $servicePrincipalId);
        $userIds = [];
        $groupIds = [];

        foreach ($assignments as $assignment) {
            $principalType = $assignment['principalType'] ?? null;
            $principalId = $assignment['principalId'] ?? null;

            if (!is_string($principalId) || $principalId === '') {
                continue;
            }

            if ($principalType === 'User') {
                $userIds[] = $principalId;
            } elseif ($principalType === 'Group') {
                $groupIds[] = $principalId;
            }
        }

        foreach (array_unique($groupIds) as $groupId) {
            foreach ($this->getGroupTransitiveMembers($graph, $groupId) as $member) {
                if (isset($member['id'])) {
                    $userIds[] = $member['id'];
                }
            }
        }

        return array_values(array_unique($userIds));
    }

    public function getAssignedRoles($userId): array
    {
        $result = ['isAdmin' => false, 'isUser' => false];

        if (!is_string($userId) || !Str::isUuid($userId)) {
            return $result;
        }

        $graph = $this->graph();
        $servicePrincipalId = config('services.azure.serviceprincipal_id');

        if (!$graph || !is_string($servicePrincipalId) || $servicePrincipalId === '') {
            return $result;
        }

        $appRoles = $this->getAppRoles($graph, $servicePrincipalId);
        $assignments = $this->getAppRoleAssignedTo($graph, $servicePrincipalId);
        $assignedRoles = [];

        foreach ($assignments as $assignment) {
            $principalId = $assignment['principalId'] ?? null;
            $principalType = $assignment['principalType'] ?? null;
            $roleId = $assignment['appRoleId'] ?? null;
            $role = $this->findRoleById($appRoles, $roleId);

            if ($role === null || !is_string($principalId)) {
                continue;
            }

            if ($principalType === 'User' && strcasecmp($principalId, $userId) === 0) {
                $assignedRoles[] = $role;
                continue;
            }

            if ($principalType === 'Group') {
                $members = $this->getGroupTransitiveMembers($graph, $principalId, $userId);

                foreach ($members as $member) {
                    if (strcasecmp((string) ($member['id'] ?? ''), $userId) === 0) {
                        $assignedRoles[] = $role;
                        break;
                    }
                }
            }
        }

        $adminRole = config('services.azure.role.admin');
        $userRole = config('services.azure.role.user');

        foreach ($assignedRoles as $assignedRole) {
            if (is_string($adminRole) && $adminRole !== '' && $assignedRole === $adminRole) {
                $result['isAdmin'] = true;
                $result['isUser'] = true;
            } elseif (is_string($userRole) && $userRole !== '' && $assignedRole === $userRole) {
                $result['isUser'] = true;
            }
        }

        return $result;
    }

    private function getAppRoles(GraphClient $graph, string $servicePrincipalId): array
    {
        $response = $graph->get('/servicePrincipals/' . rawurlencode($servicePrincipalId), [
            '$select' => 'appRoles',
        ]);

        return array_values(array_filter(
            $response['appRoles'] ?? [],
            fn ($role) => ($role['isEnabled'] ?? false) === true
        ));
    }

    private function getAppRoleAssignedTo(GraphClient $graph, string $servicePrincipalId): array
    {
        return $graph->getCollection(
            '/servicePrincipals/' . rawurlencode($servicePrincipalId) . '/appRoleAssignedTo',
            ['$select' => 'principalId,principalType,appRoleId']
        );
    }

    private function getGroupTransitiveMembers(
        GraphClient $graph,
        string $groupId,
        ?string $userId = null
    ): array {
        $query = [
            '$count' => 'true',
            '$select' => $this->allUserProperties,
        ];

        if ($userId !== null) {
            $query['$filter'] = "id eq '" . $userId . "'";
        }

        return $graph->getCollection(
            '/groups/' . rawurlencode($groupId) . '/transitiveMembers/microsoft.graph.user',
            $query,
            ['ConsistencyLevel' => 'eventual']
        );
    }

    private function findRoleById(array $appRoles, $roleId): ?string
    {
        foreach ($appRoles as $role) {
            if (isset($role['id'], $role['value']) &&
                strcasecmp((string) $role['id'], (string) $roleId) === 0) {
                return (string) $role['value'];
            }
        }

        return null;
    }

    public function cleanUserObject(array $userData, ?string $key = null)
    {
        $cleanUser = (object) [
            'id' => $userData['id'] ?? null,
            'name' => $userData['displayName'] ?? null,
            'surname' => $userData['surname'] ?? null,
            'givenName' => $userData['givenName'] ?? null,
            'userPrincipalName' => $userData['userPrincipalName'] ?? null,
            'email' => $userData[$this->mailProperty] ?? $userData['mail'] ?? null,
        ];

        return $key !== null ? ($cleanUser->{$key} ?? null) : $cleanUser;
    }
}
