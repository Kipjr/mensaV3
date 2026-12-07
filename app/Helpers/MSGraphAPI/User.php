<?php
namespace App\Helpers\MSGraphAPI;


use Microsoft\Graph\Graph;
use GuzzleHttp;
use Illuminate\Support\Str;
use Illuminate\Support\Arr;

class User {
    public $id;
    public $displayName;
    public $surname;
    public $givenName;
    public $description;
    public $userPrincipalName;
    public $email;
    public $onPremisesSamAccountName;
    public $employeeId;
    public $employeeNumber;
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
        $employeeNumberProperty = 'extension_' . $extensionAppId . '_employeeNumber';
        $descriptionProperty = 'extension_' . $extensionAppId . '_description';
        $mailProperty = 'extension_' . $extensionAppId . '_mail';

        $graph = new Graph();
        $graph->setApiVersion('beta');
        $graph->setAccessToken($token);

        $endpoint = '/me';
        $url = $endpoint . '?$count=true&$orderBy=displayName&$select=id,displayName,surname,givenName,userPrincipalName,mail,onPremisesSamAccountName,employeeId,' .
            $descriptionProperty . ',' . $employeeNumberProperty . ',' . $mailProperty;

        $request = $graph->createRequest('GET', $url)
            ->addHeaders(['ConsistencyLevel' => 'eventual'])
            ->execute();
        $content = $request->getBody();

        $this->id = $content['id'] ?? null;
        $this->displayName = $content['displayName'] ?? null;
        $this->surname = $content['surname'] ?? null;
        $this->givenName = $content['givenName'] ?? null;
        $this->userPrincipalName = $content['userPrincipalName'] ?? null;

        $description = $content[$descriptionProperty] ?? null;
        $this->description = is_array($description) ? Arr::join($description, ',') : $description;

        $this->email = $content[$mailProperty] ?? $content['mail'] ?? null;
        $this->onPremisesSamAccountName = $content['onPremisesSamAccountName'] ?? null;
        $this->employeeId = $content['employeeId'] ?? null;
        $this->employeeNumber = $content[$employeeNumberProperty] ?? null;
    }

}
