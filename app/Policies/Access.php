<?php
declare(strict_types=1);
namespace Nexora\Policies;

use Nexora\Http\Problem;
use Nexora\Repositories\Tenant;

final class Access
{
    public const ROLES = [
        'admin' => 'Organization Administrator', 'hr' => 'HR Manager', 'accountant' => 'Accountant',
        'supervisor' => 'Supervisor', 'employee' => 'Employee',
    ];
    private const GRANTS = [
        'hr' => ['workforce.read', 'workforce.write', 'attendance.read', 'attendance.write', 'leave.review', 'salary.write', 'payroll.read', 'payroll.prepare', 'reports.workforce'],
        'accountant' => ['payroll.read', 'payroll.prepare', 'payroll.pay', 'billing.write', 'expenses.write', 'reports.finance'],
        'supervisor' => ['workforce.read', 'attendance.read', 'attendance.write', 'leave.review', 'reports.workforce'],
        'employee' => [],
    ];
    private const ADMIN = ['admin.manage', 'audit.read', 'backup.manage', 'payroll.approve', 'expenses.approve'];

    public function __construct(public readonly Tenant $tenant, public readonly array $membership)
    {
    }

    public static function grants(string $role): array
    {
        $common = ['workspace', 'personal'];
        return $role === 'admin'
            ? array_values(array_unique(array_merge($common, self::ADMIN, ...array_values(self::GRANTS))))
            : [...$common, ...(self::GRANTS[$role] ?? [])];
    }

    public function can(string $permission): bool { return in_array($permission, self::grants($this->membership['role_id']), true); }
    public function require(string $permission): void
    {
        if (!$this->can($permission)) {
            throw new Problem('Your role does not have access to this page.', 403);
        }
    }

    public function employeeId(): int { return (int) ($this->membership['employee_id'] ?? 0); }
    public function role(): string { return $this->membership['role_id']; }
    public function employeeScope(string $alias = 'e'): array
    {
        return match ($this->role()) {
            'supervisor' => $this->employeeId() ? ["($alias.manager_id = ? OR $alias.id = ?)", [$this->employeeId(), $this->employeeId()]] : ['1 = 0', []],
            'employee', 'accountant' => ["$alias.id = ?", [$this->employeeId()]],
            default => ['1 = 1', []],
        };
    }

    public function employee(int $id, bool $lock = false): array
    {
        [$condition, $bind] = $this->employeeScope();
        return $this->tenant->db->one(
            "SELECT e.* FROM employees e WHERE e.organization_id=? AND e.id=? AND $condition" . ($lock ? ' FOR UPDATE' : ''),
            [$this->tenant->id, $id, ...$bind]
        ) ?? throw new Problem('This employee could not be found.', 404);
    }
}
