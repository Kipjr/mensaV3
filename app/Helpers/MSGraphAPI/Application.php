<?php

namespace App\Helpers\MSGraphAPI;

use GuzzleHttp;
use Illuminate\Support\Str;
use Illuminate\Support\Arr;

class Application {

    protected $accessToken;
    public $employeeNumberProperty;
    public $descriptionProperty;
    public $mailProperty;
    private $allUserProperties;

    public function __construct() {
        $extension_app_id = Str::remove('-', config('services.azure.extension_app_id'));
        $this->employeeNumberProperty = 'extension_' . $extension_app_id . '_employeeNumber';
        $this->descriptionProperty = 'extension_' . $extension_app_id . '_description';
        $this->mailProperty = 'extension_' . $extension_app_id . '_mail';
        $this->allUserProperties = '$select=id,displayName,surname,givenName,userPrincipalName,mail,businessPhones,onPremisesSamAccountName,employeeId,' . $this->descriptionProperty . ',' . $this->employeeNumberProperty  . ',' . $this->mailProperty;
    }

    public function getToken() {
        return $this->_token();
    }

    private function _token() {
        # https://login.microsoftonline.com/{tenant}/oauth2/v2.0/token
        $guzzle = new \GuzzleHttp\Client();
        $url = 'https://login.microsoftonline.com/' . config('services.azure.tenant') . '/oauth2/v2.0/token';
        $token = json_decode($guzzle->post($url, [
            'form_params' => [
                'client_id' => config('services.azure.client_id'),
                'client_secret' => config('services.azure.client_secret'),
                'scope' => 'https://graph.microsoft.com/.default',
                'grant_type' => 'client_credentials',
            ],
        ])->getBody()->getContents());
        return $token->access_token;
    }

    public function getUsers($topN = null, $searchProperty = null, $searchValue = null, $checkAdmin = false)
    {
        if (in_array($searchProperty, ['employeeNumber', 'description', 'email'], true) &&
            ($searchValue === null || trim((string) $searchValue) === '')) {
            return collect();
        }

        $token = $this->getToken();
        if (!$token) {
            return collect();
        }

        $graph = new \Microsoft\Graph\Graph();
        $graph
            ->setApiVersion('v1.0')
            ->setAccessToken($token);

        $top = $topN ? '&$top=' . (int) $topN : '';
        $search = '';

        switch ($searchProperty) {
            case 'employeeNumber':
                if (!$this->employeeNumberProperty) {
                    return collect();
                }
                $searchProperty = $this->employeeNumberProperty;
                $search = $searchProperty && $searchValue !== null
                    ? '&$filter=' . $searchProperty . " eq '" . rawurlencode(str_replace("'", "''", (string) $searchValue)) . "'"
                    : '';
                break;
            case 'description':
                if (!$this->descriptionProperty) {
                    return collect();
                }
                $searchProperty = $this->descriptionProperty;
                $search = $searchProperty && $searchValue !== null
                    ? '&$filter=' . $searchProperty . " eq '" . rawurlencode(str_replace("'", "''", (string) $searchValue)) . "'"
                    : '';
                break;
            case 'email':
                if (!$this->mailProperty) {
                    return collect();
                }
                $searchProperty = $this->mailProperty;
                $search = $searchProperty && $searchValue !== null
                    ? '&$filter=' . $searchProperty . " eq '" . rawurlencode(str_replace("'", "''", (string) $searchValue)) . "'"
                    : '';
                break;
            default:
                if ($searchProperty && $searchValue !== null) {
                    $search = '&$search="' . $searchProperty . ':' .
                        str_replace('"', '\\"', (string) $searchValue) . '"';
                }
                break;
        }

        $endpoint = '/users?$count=true' . $top . $search . '&' . $this->allUserProperties;
        $users = $graph
            ->createCollectionRequest('GET', $endpoint)
            ->addHeaders(['ConsistencyLevel' => 'eventual'])
            ->execute();

        $userCollection = collect();

        $body = $users->getBody();

        foreach (($body['value'] ?? []) as $userData) {
            $userCollection->push(new \Microsoft\Graph\Model\User($userData));
        }

        while ($topN === null && ($url = $users->getNextLink())) {
            $users = $graph
                ->createCollectionRequest('GET', $url)
                ->addHeaders(['ConsistencyLevel' => 'eventual'])
                ->execute();

            $body = $users->getBody();

            foreach (($body['value'] ?? []) as $userData) {
                $userCollection->push(new \Microsoft\Graph\Model\User($userData));
            }
        }

        if ($userCollection->isEmpty()) {
            return collect();
        }

        $cleanupUsers = $userCollection->map(function ($user) use ($checkAdmin) {
            $user = $this->cleanUserObject($user);

            if ($checkAdmin) {
                $roles = $this->getAssignedRoles($user->id);
                $user->mensa_admin = (bool) ($roles['isAdmin'] ?? false);
            }

            return $user;
        });

        $appUserIds = $this->getAllAppUsers() ?? [];

        return $cleanupUsers->whereIn('id', $appUserIds)->values();
    }

    private function getAzureInfoBy($field, $value)
    {
        $users = $this->getUsers(null, $field, $value, false);

        return $users?->first();
    }

    public function searchAzureUsers($name)
    {
        $name = trim((string) $name);

        if ($name === '' || !preg_match('/^[\p{L}\p{N} ._\'-]+$/u', $name)) {
            return collect();
        }

        return $this->getUsers(50, 'displayName', $name, false)
            ->filter(fn ($user) => !empty($user->lidnummer))
            ->map(function ($user) {
                return [
                    'name' => $user->name,
                    'lidnummer' => $user->lidnummer,
                ];
            })
            ->values();
    }

    public function saveAzureUser($user)
    {
        if (empty($user->id) || empty($user->lidnummer) || empty($user->name)) {
            return null;
        }

        $dbUser = \App\Models\User::firstOrNew(['id' => $user->id]);

        $dbUser->lidnummer = $user->lidnummer;
        $dbUser->name = $user->name;
        $dbUser->email = $user->email;

        $roles = $this->getAssignedRoles($user->id);
        $dbUser->mensa_admin = (bool) ($roles['isAdmin'] ?? false);
        $dbUser->save();

        return $dbUser;
    }


    public function getAzureUserBy($field, $value) {
        $AzureInfo = $this->getAzureInfoBy($field, $value);
        if ($AzureInfo == null)
            return null;

        return $this->saveAzureUser($AzureInfo);
    }


    public function getAllAppUsers()
    {
        $token = $this->getToken();
        if (!$token) {
            return [];
        }

        $graph = new \Microsoft\Graph\Graph();
        $graph
            ->setApiVersion('beta')
            ->setAccessToken($token);

        $servicePrincipalId = config('services.azure.serviceprincipal_id');
        $roleAssignments = $this->getAppRoleAssignedTo($graph, $servicePrincipalId);

        $userList = [];
        $groupList = [];

        foreach ($roleAssignments ?? [] as $assignment) {
            $principalType = $assignment->getPrincipalType();
            $principalId = $assignment->getPrincipalId();

            if ($principalType === 'User' && $principalId) {
                $endpoint = '/users/' . $principalId . '?' . $this->allUserProperties;
                $user = $graph->createRequest('GET', $endpoint)
                    ->addHeaders(['ConsistencyLevel' => 'eventual'])
                    ->setReturnType(\Microsoft\Graph\Model\User::class)
                    ->execute();

                $userList[] = $this->cleanUserObject($user, 'id');
            } elseif ($principalType === 'Group' && $principalId) {
                $groupList[] = $principalId;
            }
        }

        foreach (array_unique($groupList) as $groupId) {
            $groupMembers = $this->getGroupTransitiveMembers($graph, $groupId);

            foreach ($groupMembers ?? [] as $member) {
                $userList[] = $this->cleanUserObject($member, 'id');
            }
        }

        return array_values(array_unique($userList));
    }

    public function getAssignedRoles($userId)
    {
        $userRoleAssignment = [
            'isAdmin' => false,
            'isUser' => false,
        ];

        if (!is_string($userId) || $userId === '') {
            return $userRoleAssignment;
        }

        $token = $this->getToken();
        if (!$token) {
            return $userRoleAssignment;
        }

        $graph = new \Microsoft\Graph\Graph();
        $graph
            ->setApiVersion('beta')
            ->setAccessToken($token);

        $servicePrincipalId = config('services.azure.serviceprincipal_id');
        $appRoles = $this->getAppRoles($graph, $servicePrincipalId);
        $roleAssignments = $this->getAppRoleAssignedTo($graph, $servicePrincipalId);

        $assignedRoles = [];

        foreach ($roleAssignments ?? [] as $assignment) {
            $properties = $assignment->getProperties();
            $principalId = $properties['principalId'] ?? null;
            $roleId = $properties['appRoleId'] ?? null;
            $principalType = $properties['principalType'] ?? null;
            $role = $this->findRoleById($appRoles, $roleId);

            if ($role === null) {
                continue;
            }

            if ($principalType === 'User' && is_string($principalId) && strcasecmp($principalId, (string) $userId) === 0) {
                $assignedRoles[] = $role;
                continue;
            }

            if ($principalType !== 'Group' || !$principalId) {
                continue;
            }

            // Do not infer membership from a group response. Confirm the current
            // user's object ID explicitly before applying the group's app role.
            $groupMembers = $this->getGroupTransitiveMembers($graph, $principalId, $userId);
            foreach ($groupMembers ?? [] as $member) {
                if (strcasecmp((string) ($member->getProperties()['id'] ?? ''), (string) $userId) === 0) {
                    $assignedRoles[] = $role;
                    break;
                }
            }
        }

        $adminRole = config('services.azure.role.admin');
        $userRole = config('services.azure.role.user');

        foreach ($assignedRoles as $assignedRole) {
            if (is_string($adminRole) && $adminRole !== '' && $assignedRole === $adminRole) {
                $userRoleAssignment['isAdmin'] = true;
                $userRoleAssignment['isUser'] = true;
            } elseif (is_string($userRole) && $userRole !== '' && $assignedRole === $userRole) {
                $userRoleAssignment['isUser'] = true;
            }
        }

        return $userRoleAssignment;
    }

        private function getAppRoles($graph, $servicePrincipalId) {
            # https://graph.microsoft.com/beta/servicePrincipals/${servicePrincipalId}?$select=appRoles
            /*
        [allowedMemberTypes] => [
            "User
        ],
        [description] =>
        [displayName] User,
        [id] => SOME_GUID
        [isEnabled] => true,
        [origin] => Application,
        [value] => SOME_VALUE,
        [isPreAuthorizationRequired] => false,
        [isPrivate] => false
        */
            $response = $graph->createRequest('GET', "/servicePrincipals/$servicePrincipalId" . '?$select=appRoles')
            ->addHeaders(["Content-Type" => "application/json"])
            ->setReturnType(\Microsoft\Graph\Model\ServicePrincipal::class)
            ->execute();
            $appRoles = $response->getProperties()['appRoles'] ?? [];
            $enabledAppRoles = array_filter($appRoles, function ($role) {
                return ($role['isEnabled'] ?? false) === true;
            });
            return $enabledAppRoles;
        }

        private function getAppRoleAssignedTo($graph, $servicePrincipalId)
        {
            $endpoint = "/servicePrincipals/$servicePrincipalId/appRoleAssignedTo";
            $response = $graph->createCollectionRequest('GET', $endpoint)->execute();
            $assignments = collect();

            do {
                $body = $response->getBody();

                foreach (($body['value'] ?? []) as $assignment) {
                    $assignments->push(new \Microsoft\Graph\Model\AppRoleAssignment($assignment));
                }

                $url = $response->getNextLink();
                if ($url) {
                    $response = $graph->createCollectionRequest('GET', $url)->execute();
                }
            } while ($url);

            return $assignments;
        }

        private function getGroupTransitiveMembers($graph, $groupId, $UserId = null)
        {
            $endpoint = "/groups/$groupId/transitiveMembers" .
                '?$count=true&' . $this->allUserProperties .
                ($UserId ? '&$filter=id eq \'' . $UserId . '\'' : '');

            $response = $graph->createCollectionRequest('GET', $endpoint)
                ->addHeaders([
                    "Content-Type" => "application/json",
                    "ConsistencyLevel" => "eventual",
                ])
                ->execute();

            $members = collect();

            do {
                $body = $response->getBody();

                foreach (($body['value'] ?? []) as $member) {
                    $members->push(new \Microsoft\Graph\Model\User($member));
                }

                $url = $response->getNextLink();
                if ($url) {
                    $response = $graph->createCollectionRequest('GET', $url)
                        ->addHeaders([
                            "Content-Type" => "application/json",
                            "ConsistencyLevel" => "eventual",
                        ])
                        ->execute();
                }
            } while ($url);

            return $members;
        }

        private function findRoleById($appRoles, $roleId) {
            foreach ($appRoles as $role) {
                if (strcasecmp((string) $role['id'], (string) $roleId) === 0) {
                    return $role['value'];
                }
            }
            return null;
        }


    function cleanUserObject($userObj, $key = null)
    {
        $properties = $userObj->getProperties();
        $description = $properties[$this->descriptionProperty] ?? null;

        $cleanObj = new \stdClass();
        $cleanObj->id = $userObj->getId();
        $cleanObj->name = $userObj->getDisplayName();
        $cleanObj->surname = $userObj->getSurname();
        $cleanObj->givenName = $userObj->getGivenName();
        $cleanObj->userPrincipalName = $userObj->getUserPrincipalName();
        $cleanObj->email = $properties[$this->mailProperty] ?? $userObj->getMail();
        $cleanObj->phonenumber = $userObj->getBusinessPhones()[0] ?? null;
        $cleanObj->onPremisesSamAccountName = $userObj->getOnPremisesSamAccountName();
        $cleanObj->employeeId = $userObj->getEmployeeId();
        $cleanObj->description = is_array($description) ? ($description[0] ?? null) : $description;
        $cleanObj->lidnummer = $properties[$this->employeeNumberProperty] ?? null;

        return $key !== null ? ($cleanObj->$key ?? null) : $cleanObj;
    }
}