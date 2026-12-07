<?php
use Nexora\Controllers\{AuthController,WorkforceController,WorkspaceController};
$router->add('GET','/api/search',[WorkspaceController::class,'search','workspace']);
$router->add('GET','/api/dashboard',[WorkspaceController::class,'dashboardJson','workspace']);
$router->add('POST','/api/preferences',[AuthController::class,'profile','workspace']);
$router->add('POST','/api/attendance',[WorkforceController::class,'mark','attendance.write']);
