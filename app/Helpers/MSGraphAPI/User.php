<?php
namespace App\Helpers\MSGraphAPI;


use Microsoft\Graph\Graph;
use GuzzleHttp;
use Illuminate\Support\Str;

class User {
    public $id;
    public $displayName;
    public $surname;
    public $givenName;
    public $description;
    public $userPrincipalName;
    public $email;
    public $onPremisesSamAccountName;
    public $isAdmin;
    public $isUser;

    public function __construct()
    {

    }

    public function getUserInfo($token)
    {
        if (!$token) {
            return;
        }

        $extensionAppId = Str::remove('-', config('services.azure.extension_app_id'));
        $mailProperty = 'extension_' . $extensionAppId . '_mail';

        $graph = new Graph();
        $graph->setApiVersion('beta');
        $graph->setAccessToken($token);

        $endpoint = '/me';
        $url = $endpoint . '?$select=id,displayName,mail,' . $mailProperty;

        $request = $graph->createRequest('GET', $url)
            ->addHeaders(['ConsistencyLevel' => 'eventual'])
            ->execute();
        $content = $request->getBody();

        $this->id = $content['id'] ?? null;
        $this->displayName = $content['displayName'] ?? null;
        $this->surname = $content['surname'] ?? null;
        $this->givenName = $content['givenName'] ?? null;
        $this->userPrincipalName = $content['userPrincipalName'] ?? null;

        $this->email = $content[$mailProperty] ?? $content['mail'] ?? null;
    }

}
