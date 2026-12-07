<?php
declare(strict_types=1);
namespace Nexora\Services;

use Nexora\Domain\Input;
use Nexora\Domain\Money;
use Nexora\Http\Problem;
use Nexora\Policies\Access;
use Nexora\Repositories\Tenant;

final class Catalog
{
    public readonly array $definitions;
    private readonly Tenant $t;

    public function __construct(private readonly Access $access)
    {
        $this->definitions = require BASE_PATH . '/config/resources.php';
        $this->t = $access->tenant;
    }

    public function definition(string $module): array
    {
        return $this->definitions[$module] ?? throw new Problem('Page unavailable.', 404);
    }

    public function options(string $table): array
    {
        $label = $table === 'employees' ? 'full_name' : 'name';
        [$condition, $scope] = $table === 'employees' ? $this->access->employeeScope() : ['1=1', []];
        return array_column($this->t->db->all(
            "SELECT e.id,e.$label FROM $table e WHERE e.organization_id=? AND e.archived_at IS NULL AND $condition ORDER BY e.$label",
            [$this->t->id, ...$scope]
        ), $label, 'id');
    }

    public function list(string $module, array $filters): array
    {
        [, , $permission, , $table, $label] = $this->definition($module);
        $this->access->require($permission);
        $q = Input::text($filters, 'q', 100, false) ?? '';
        $page = Input::integer($filters['page'] ?? 1, 1, 100000, 'Page');
        $show = Input::choice($filters['show'] ?? 'current', ['current','archived','all'], 'visibility');
        $where = 'e.organization_id=?';
        $args = [$this->t->id];
        if ($show !== 'all') {
            $where .= $show === 'current' ? ' AND e.archived_at IS NULL' : ' AND e.archived_at IS NOT NULL';
        }
        if ($q !== '') {
            $columns = match($module) {
                'employees' => ['full_name','code','email'],
                'customers' => ['name','code','email'],
                'departments' => ['name','code'],
                default => [$label],
            };
            $where .= ' AND (' . implode(' OR ', array_map(static fn ($column) => "e.$column LIKE ?", $columns)) . ')';
            $args = [...$args, ...array_fill(0, count($columns), '%' . $q . '%')];
        }
        if ($module === 'employees') {
            [$scope, $params] = $this->access->employeeScope();
            $where .= ' AND ' . $scope;
            $args = [...$args, ...$params];
        }
        $filtersByModule = [
            'employees' => ['department_id' => 'id', 'employment_status' => ['active','inactive']],
            'expenses' => ['category_id' => 'id', 'status' => ['pending','approved','rejected']],
        ];
        foreach (($filtersByModule[$module] ?? []) as $key => $values) {
            if (!empty($filters[$key])) {
                $where .= " AND e.$key=?";
                $args[] = $values === 'id' ? Input::id($filters[$key]) : Input::choice($filters[$key], $values, $key);
            }
        }
        if ($module === 'expenses') {
            foreach (['from'=>'>=', 'through'=>'<='] as $key=>$operator) {
                if (!empty($filters[$key])) {
                    $where .= " AND e.expense_date $operator ?";
                    $args[] = Input::date($filters[$key]);
                }
            }
        }
        $total = (int) $this->t->db->scalar("SELECT COUNT(*) FROM $table e WHERE $where", $args);
        $pages = max(1, (int) ceil($total / 15));
        $page = min($page, $pages);
        $offset = ($page - 1) * 15;
        $extra = $module === 'departments' ? ', (SELECT COUNT(*) FROM employees x WHERE x.organization_id=e.organization_id AND x.department_id=e.id AND x.archived_at IS NULL) AS employee_count' : '';
        $sort = $filters['sort'] ?? 'name';
        $order = $sort === 'newest' ? 'e.id DESC' : "e.$label ASC, e.id ASC";
        $rows = $this->t->db->all("SELECT e.* $extra FROM $table e WHERE $where ORDER BY $order LIMIT 15 OFFSET $offset", $args);
        return compact('rows','total','page','pages','q','show');
    }

    public function find(string $module, int $id): array
    {
        [, , $permission, , $table] = $this->definition($module);
        $this->access->require($permission);
        return $module === 'employees' ? $this->access->employee($id) : $this->t->find($table, $id);
    }

    public function save(string $module, int $id, array $data, array $upload = []): int
    {
        [, , , $write, $table, , , $fields] = $this->definition($module);
        $this->access->require($write);
        $values = [];
        foreach ($fields as $key => $field) {
            [$label, $kind, $format, $required] = array_pad($field, 4, null);
            $required ??= true;
            $raw = $data[$key] ?? null;
            $values[$key] = match ($kind) {
                'text','textarea' => Input::text($data, $key, $format, $required, $label),
                'email' => Input::email($data, $key, $required),
                'date' => (!$required && !$raw) ? null : Input::date($raw, $label),
                'select' => Input::choice($raw, $format, strtolower($label)),
                'ref' => (!$required && !$raw) ? null : $this->ref($format, Input::id($raw)),
                'bool' => (int) ($raw === '1'),
                'int' => Input::integer($raw, $key === 'standard_minutes' ? 1 : 0, $format, $label),
                'time' => Input::time($raw),
                'money' => Money::parse($raw, $this->t->scale(), $label),
                'days' => Input::workdays($raw),
            };
        }
        if ($module === 'employees') {
            if ($values['end_date'] && $values['end_date'] < $values['joining_date']) {
                throw new Problem('End date must be on or after the joining date.');
            }
            if ($values['employment_status'] === 'inactive' && !$values['end_date']) {
                throw new Problem('Inactive employees require an end date for historical payroll.');
            }
            if ($values['employment_status'] === 'active' && $values['end_date'] && $values['end_date'] < $this->t->today()) {
                throw new Problem('Set an employee with a past end date to inactive.');
            }
            if ($id && $values['manager_id']) {
                $manager = $values['manager_id'];
                $seen = [$id];
                while ($manager) {
                    if (in_array($manager, $seen, true)) {
                        throw new Problem('This manager selection creates a reporting cycle.');
                    }
                    $seen[] = $manager;
                    $manager = (int) ($this->t->find('employees', $manager)['manager_id'] ?? 0);
                }
            }
        }
        if ($module === 'shifts') {
            $start = new \DateTimeImmutable($values['start_time']);
            $end = new \DateTimeImmutable($values['end_time']);
            $minutes = (int) (($end->getTimestamp() - $start->getTimestamp() + 86400) % 86400 / 60);
            if ($minutes < $values['break_minutes'] + $values['standard_minutes']) {
                throw new Problem('Scheduled time must cover standard working time and breaks.');
            }
        }
        if ($module === 'expenses' && (!$values['amount_minor'] || $values['expense_date'] > $this->t->today())) {
            throw new Problem('Enter a positive amount and a date on or before today.');
        }

        return $this->t->db->transaction(function () use ($id, $values, $upload, $module, $table) {
            $old = $id ? $this->t->find($table, $id, true) : null;
            if ($old && $old['archived_at']) {
                throw new Problem('Restore this record before editing.');
            }
            if ($module === 'expenses') {
                if ($old && $old['status'] === 'approved' && $this->t->settings['expense_approval'] && !$this->access->can('expenses.approve')) {
                    throw new Problem('An administrator must edit an approved expense.', 403);
                }
                if (Files::provided($upload)) {
                    $values['file_id'] = (new Files($this->t))->store($upload, 'expense');
                }
                if (!$old) {
                    $values['created_by'] = $this->t->userId;
                    $values['status'] = $this->t->settings['expense_approval'] ? 'pending' : 'approved';
                }
            }
            if ($module === 'employees' && Files::provided($upload)) {
                $values['photo_id'] = (new Files($this->t))->store($upload, 'photo', true);
            }
            if ($id) {
                $this->t->update($table, $id, $values);
            } else {
                $id = $this->t->insert($table, $values);
            }
            $this->t->audit($old ? 'record.updated' : 'record.created', $module, $id);
            if (!$old && $module === 'employees') {
                $this->t->notify('workforce.write', 'Employee added', $values['full_name'] . ' was added to the directory.', '/employees/' . $id);
            }
            if ($module === 'expenses' && ($values['status'] ?? '') === 'pending') {
                $this->t->notify('expenses.approve', 'Expense awaiting approval', 'An expense is ready for review.', '/expenses/' . $id);
            }
            return $id;
        });
    }

    private function ref(string $table, int $id): int
    {
        if ($this->t->find($table, $id)['archived_at']) {
            throw new Problem('Choose an active record.');
        }
        return $id;
    }

    public function archive(string $module, int $id, bool $restore): void
    {
        [, , , $write, $table] = $this->definition($module);
        $this->access->require($write);
        $this->t->db->transaction(function () use ($module, $id, $restore, $table) {
            $row = $this->t->find($table, $id, true);
            $values = ['archived_at' => $restore ? null : gmdate('Y-m-d H:i:s')];
            if ($table === 'employees') {
                if ($restore && !$row['archived_at']) {
                    throw new Problem('This employee is already active in the directory.');
                }
                if (!$restore && $row['archived_at']) {
                    throw new Problem('This employee is already archived.');
                }
                if (!$restore && $row['joining_date'] > $this->t->today()) {
                    throw new Problem('Edit the employee dates before archiving a future employee.');
                }
                $values += $restore
                    ? ['employment_status' => 'active', 'end_date' => null]
                    : ['employment_status' => 'inactive', 'end_date' => min($row['end_date'] ?? $this->t->today(), $this->t->today())];
            }
            $this->t->update($table, $id, $values);
            $this->t->audit($restore ? 'record.restored' : 'record.archived', $module, $id);
        });
    }

    public function importEmployees(array $file): int
    {
        $this->access->require('workforce.write');
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 2_000_000) {
            throw new Problem('Choose a CSV file up to 2 MB.');
        }
        $csv = fopen($file['tmp_name'], 'rb');
        try {
            return $this->t->db->transaction(function () use ($csv) {
                $header = fgetcsv($csv, 0, ',', '"', '');
                if ($header) {
                    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
                }
                $valid = ['code','full_name','joining_date','end_date','email','phone','address','employment_type','employment_status'];
                if (!$header || array_diff($header, $valid) || array_diff(['code','full_name','joining_date','employment_type'], $header) || count(array_unique($header)) !== count($header)) {
                    throw new Problem('CSV headers must include code, full_name, joining_date and employment_type. Use the download template.');
                }
                $i = 0;
                while (($line = fgetcsv($csv, 0, ',', '"', '')) !== false) {
                    if ($line === [null]) {
                        continue;
                    }
                    if (count($line) !== count($header) || ++$i > 500) {
                        throw new Problem('Check the CSV columns and limit each import to 500 employees.');
                    }
                    try {
                        $this->save('employees', 0, array_combine($header, $line) + ['employment_status' => 'active']);
                    } catch (Problem $ex) {
                        throw new Problem('CSV record ' . $i . ' · ' . $ex->getMessage());
                    }
                }
                return $i;
            });
        } finally {
            fclose($csv);
        }
    }
}
