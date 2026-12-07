<?php
declare(strict_types=1);
namespace Nexora\Services;

use Nexora\Repositories\Tenant;

final class Backup
{
    private const TABLES = [
        'organization_settings', 'departments', 'designations', 'employees', 'employee_documents',
        'shifts', 'shift_assignments', 'attendance', 'attendance_adjustments', 'holidays', 'leave_types',
        'leave_balances', 'leave_requests', 'salary_structures', 'salary_components', 'payroll_runs',
        'payroll_entries', 'payroll_entry_components', 'payslips', 'customers', 'invoices', 'invoice_items',
        'quotations', 'quotation_items', 'payments', 'expenses', 'expense_categories', 'audit_logs', 'notifications',
    ];

    public function __construct(private readonly Tenant $t) {}

    public function create(): int
    {
        return $this->t->db->transaction(function () {
            $db = $this->t->db;
            $data = ['format' => 'nexora-organization-1', 'exported_at' => gmdate(DATE_ATOM), 'organization' => $this->t->org, 'tables' => []];
            foreach (self::TABLES as $table) {
                $data['tables'][$table] = $db->all("SELECT * FROM $table WHERE organization_id=?", [$this->t->id]);
            }
            $data['tables']['memberships'] = $db->all(
                'SELECT m.*,u.name,u.email FROM organization_memberships m JOIN users u ON u.id=m.user_id WHERE m.organization_id=?',
                [$this->t->id]
            );
            $files = new Files($this->t);
            $data['attachments'] = [];
            foreach ($db->all("SELECT * FROM files WHERE organization_id=? AND purpose<>'backup'", [$this->t->id]) as $file) {
                $content = file_get_contents($files->verified($file));
                unset($file['disk_key']);
                $data['attachments'][] = $file + ['base64' => base64_encode($content)];
            }
            $name = 'nexora-organization-' . $this->t->id . '-' . gmdate('Ymd-His') . '.json';
            $file = $files->save(json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), $name, 'application/json', 'backup');
            $id = $this->t->insert('backups', ['file_id' => $file, 'created_by' => $this->t->userId]);
            $this->t->audit('backup.created', 'backup', $id);
            return $id;
        });
    }
}
