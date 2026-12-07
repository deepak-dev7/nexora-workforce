<?php
declare(strict_types=1);

use Nexora\Domain\Input;
use Nexora\Policies\Access;
use Nexora\Repositories\Tenant;

$db = require dirname(__DIR__) . '/bootstrap/app.php';
if (count($argv) < 4) {
    fwrite(STDERR, "Usage: php scripts/membership.php ORGANIZATION_ID ACCOUNT_EMAIL ROLE [EMPLOYEE_ID]\n");
    exit(2);
}
$org = Input::id($argv[1]);
$email = Input::email(['email'=>$argv[2]]);
$role = Input::choice($argv[3],array_keys(Access::ROLES),'role');
$employee = isset($argv[4]) ? Input::id($argv[4]) : null;
if (in_array($role,['employee','supervisor'],true) && !$employee) { throw new RuntimeException('Link an employee for this role.'); }
$t = new Tenant($db,$org);
$user = $db->scalar('SELECT id FROM users WHERE email=?',[$email]);
if (!$user) { throw new RuntimeException('Account unavailable.'); }
if ($employee) { $t->find('employees',$employee); }
$db->transaction(function () use ($t,$user,$role,$employee) {
    $t->insert('organization_memberships',['user_id'=>$user,'role_id'=>$role,'employee_id'=>$employee]);
    $t->audit('membership.linked','user',(int)$user,['role'=>$role]);
});
echo "Membership linked.\n";
