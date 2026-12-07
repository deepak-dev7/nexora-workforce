<?php
declare(strict_types=1);
namespace Nexora\Controllers;

use Nexora\Domain\Input;
use Nexora\Http\Problem;
use Nexora\Policies\Access;
use Nexora\Services\Backup;
use Nexora\Services\Files;

final class AdminController extends Controller
{
    public function settings(): void
    {
        $this->page('admin/settings','Organization settings',['organization'=>$this->t->org,'settings'=>$this->t->settings],'settings');
    }

    public function saveSettings(): void
    {
        $org = $this->app->accounts->organizationFields($_POST);
        $settings = $this->app->accounts->settingFields($_POST);
        $this->t->db->transaction(function () use ($org,$settings) {
            $db = $this->t->db;
            $db->query('SELECT organization_id FROM organization_settings WHERE organization_id=? FOR UPDATE',[$this->t->id]);
            if ($settings['currency'] !== $this->t->currency()) {
                foreach (['salary_structures','payroll_runs','invoices','quotations','expenses','customers'] as $table) {
                    if ($db->scalar("SELECT 1 FROM $table WHERE organization_id=? LIMIT 1",[$this->t->id])) {
                        throw new Problem('The currency cannot change after financial or customer records exist.');
                    }
                }
            }
            $files = new Files($this->t);
            if (Files::provided($_FILES['logo'] ?? [])) { $org['logo_id'] = $files->store($_FILES['logo'],'brand',true); }
            if (Files::provided($_FILES['signature'] ?? [])) { $settings['signature_id'] = $files->store($_FILES['signature'],'signature',true); }
            if (($_POST['remove_logo'] ?? '') === '1') { $org['logo_id'] = null; }
            if (($_POST['remove_signature'] ?? '') === '1') { $settings['signature_id'] = null; }
            $db->update('organizations',$org,'id=?',[$this->t->id]);
            $db->update('organization_settings',$settings,'organization_id=?',[$this->t->id]);
            $this->t->audit('organization.settings_updated','organization',$this->t->id);
        });
        flash('Organization settings saved.');
        redirect('/settings');
    }

    public function users(): void
    {
        $rows = $this->t->db->all('SELECT m.*,u.name,u.email,e.full_name FROM organization_memberships m JOIN users u ON u.id=m.user_id LEFT JOIN employees e ON e.organization_id=m.organization_id AND e.id=m.employee_id WHERE m.organization_id=? ORDER BY u.name',[$this->t->id]);
        $employees = $this->catalog->options('employees');
        $roles = Access::ROLES;
        $permissions = array_map([Access::class,'grants'],array_keys($roles));
        $this->page('admin/users','Users and permissions',compact('rows','employees','roles','permissions'),'users');
    }

    public function saveUser(string $record = '0'): void
    {
        $this->app->accounts->saveMember($this->t,(int) $record,$_POST);
        flash('Membership saved.');
        redirect('/users');
    }

    public function audit(): void
    {
        $q = Input::text($_GET,'q',100,false);
        $base = 'FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id WHERE a.organization_id=? AND (? IS NULL OR a.action LIKE ? OR a.resource LIKE ? OR u.name LIKE ?)';
        $args = [$this->t->id,$q,"%$q%","%$q%","%$q%"];
        $total = (int) $this->t->db->scalar("SELECT COUNT(*) $base",$args);
        $pages = max(1,(int) ceil($total/30));
        $page = min($pages,Input::integer($_GET['page'] ?? 1,1,100000,'Page'));
        $offset = ($page-1)*30;
        $rows = $this->t->db->all("SELECT a.*,u.name actor $base ORDER BY a.id DESC LIMIT 30 OFFSET $offset",$args);
        $this->page('admin/audit','Audit logs',compact('rows','q','total','pages','page'),'audit');
    }

    public function backups(): void
    {
        $rows = $this->t->db->all('SELECT b.id,b.created_at,f.filename,f.bytes,f.sha256 FROM backups b JOIN files f ON f.organization_id=b.organization_id AND f.id=b.file_id WHERE b.organization_id=? ORDER BY b.id DESC',[$this->t->id]);
        $this->page('admin/backups','Backup and restore',compact('rows'),'backups');
    }

    public function newBackup(): void
    {
        (new Backup($this->t))->create();
        flash('Organization backup created.');
        redirect('/backups');
    }

    public function download(string $record): void
    {
        $row = $this->t->find('backups',(int) $record);
        $this->t->audit('backup.downloaded','backup',(int) $record);
        (new Files($this->t))->download((int) $row['file_id'],'backup');
    }
}
