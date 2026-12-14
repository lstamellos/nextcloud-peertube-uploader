<?php

declare(strict_types=1);

return [
	'routes' => [
		['name' => 'settings#save', 'url' => '/settings', 'verb' => 'POST'],
		['name' => 'account#index', 'url' => '/accounts', 'verb' => 'GET'],
		['name' => 'account#connect', 'url' => '/accounts', 'verb' => 'POST'],
		['name' => 'account#ssoStart', 'url' => '/sso-start', 'verb' => 'POST'],
		['name' => 'account#ssoCallback', 'url' => '/sso-callback', 'verb' => 'GET'],
		['name' => 'account#destroy', 'url' => '/accounts/{id}', 'verb' => 'DELETE'],
		['name' => 'account#options', 'url' => '/accounts/{id}/options', 'verb' => 'GET'],
		['name' => 'upload#create', 'url' => '/uploads', 'verb' => 'POST'],
		['name' => 'upload#index', 'url' => '/uploads', 'verb' => 'GET'],
	],
];
