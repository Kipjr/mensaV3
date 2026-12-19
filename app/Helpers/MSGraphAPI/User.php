<?php

namespace App\Helpers\MSGraphAPI;

class User
{
    public $id;
    public $displayName;
    public $surname;
    public $givenName;
    public $userPrincipalName;
    public $email;
    public $isAdmin;
    public $isUser;

    public function getUserInfo($token): void
    {
        if (!is_string($token) || $token === '') {
            throw new \InvalidArgumentException('A Microsoft Graph access token is required.');
        }

        $extensionAppId = str_replace('-', '', (string) config('services.azure.extension_app_id'));
        $mailProperty = 'extension_' . $extensionAppId . '_mail';

        $graph = new GraphClient($token);
        $content = $graph->get('/me', [
            '$select' => 'id,displayName,surname,givenName,userPrincipalName,mail,' . $mailProperty,
        ]);

        $this->id = $content['id'] ?? null;
        $this->displayName = $content['displayName'] ?? null;
        $this->surname = $content['surname'] ?? null;
        $this->givenName = $content['givenName'] ?? null;
        $this->userPrincipalName = $content['userPrincipalName'] ?? null;
        $this->email = $content[$mailProperty] ?? $content['mail'] ?? null;
    }
}
