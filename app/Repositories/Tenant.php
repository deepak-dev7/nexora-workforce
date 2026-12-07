<?php
declare(strict_types=1);
namespace Nexora\Repositories;

use Nexora\Http\Problem;

final class Tenant
{
    public readonly array $settings;
    public readonly array $org;

    public function __construct(public readonly Database $db, public readonly int $id, public readonly ?int $userId = null)
    {
        $this->org = $db->one('SELECT * FROM organizations WHERE id = ?', [$id]) ?? throw new Problem('Organization unavailable.', 404);
        $this->settings = $db->one('SELECT * FROM organization_settings WHERE organization_id = ?', [$id]) ?? throw new Problem('Organization settings unavailable.', 404);
    }

    public function find(string $table, int $id, bool $lock = false): array
    {
        return $this->db->one("SELECT * FROM $table WHERE organization_id = ? AND id = ?" . ($lock ? ' FOR UPDATE' : ''), [$this->id, $id])
            ?? throw new Problem('This record could not be found.', 404);
    }

    public function insert(string $table, array $values): int { return $this->db->insert($table, ['organization_id' => $this->id] + $values); }
    public function update(string $table, int $id, array $values): int { return $this->db->update($table, $values, 'organization_id = ? AND id = ?', [$this->id, $id]); }
    public function today(): string { return (new \DateTimeImmutable('now', new \DateTimeZone($this->settings['timezone'])))->format('Y-m-d'); }
    public function now(): string { return (new \DateTimeImmutable('now', new \DateTimeZone($this->settings['timezone'])))->format('Y-m-d H:i:s'); }
    public function currency(): string { return $this->settings['currency']; }
    public function scale(): int { return $this->currency() === 'JPY' ? 0 : 2; }

    public function audit(string $action, string $resource, ?int $id = null, array $details = []): void
    {
        $this->insert('audit_logs', [
            'user_id' => $this->userId, 'action' => $action, 'resource' => $resource,
            'resource_id' => $id, 'details' => $details ? json_encode($details, JSON_THROW_ON_ERROR) : null,
        ]);
    }

    public function notify(string $permission, string $title, string $body, string $path, ?string $key = null): void
    {
        $this->db->query(
            'INSERT INTO notifications (organization_id,user_id,title,body,link,event_key)
             SELECT m.organization_id,m.user_id,?,?,?,? FROM organization_memberships m
             JOIN role_permissions r ON r.role_id=m.role_id
             WHERE m.organization_id=? AND m.active=1 AND r.permission_id=?
             ON DUPLICATE KEY UPDATE id=notifications.id',
            [$title, $body, $path, $key, $this->id, $permission]
        );
    }

    public function notifyEmployee(int $employee, string $title, string $body, string $path): void
    {
        $this->db->query(
            'INSERT INTO notifications (organization_id,user_id,title,body,link)
             SELECT organization_id,user_id,?,?,? FROM organization_memberships
             WHERE organization_id=? AND employee_id=? AND active=1',
            [$title, $body, $path, $this->id, $employee]
        );
    }
}
