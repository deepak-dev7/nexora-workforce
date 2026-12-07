<?php
declare(strict_types=1);
namespace Nexora\Services;

use Nexora\Domain\Input;
use Nexora\Domain\Money;
use Nexora\Http\Problem;
use Nexora\Repositories\Tenant;

final class Compensation
{
    public function __construct(private readonly Tenant $t) {}

    public function save(int $employee, array $data): int
    {
        $effective = Input::month($data['effective_on'] ?? null);
        $kind = Input::choice($data['salary_type'] ?? null, ['monthly','daily','hourly'], 'salary type');
        $rate = Money::parse($data['rate'] ?? null, $this->t->scale(), 'Base rate');
        $components = $data['components'] ?? [];
        if (!is_array($components) || count($components) > 30 || !$rate) {
            throw new Problem('Enter a positive base rate and up to 30 components.');
        }
        return $this->t->db->transaction(function () use ($employee, $effective, $kind, $rate, $components) {
            $this->t->find('employees', $employee, true);
            if ($this->t->db->scalar("SELECT id FROM payroll_runs WHERE organization_id=? AND period>=? AND status IN ('pending_approval','approved','paid') LIMIT 1", [$this->t->id, $effective])) {
                throw new Problem('Choose an effective month after the latest submitted payroll.');
            }
            $id = $this->t->insert('salary_structures', ['employee_id' => $employee, 'effective_on' => $effective, 'salary_type' => $kind, 'rate_minor' => $rate]);
            foreach ($components as $component) {
                if (!is_array($component)) {
                    throw new Problem('A salary component is invalid.');
                }
                if (empty($component['label']) && empty($component['amount'])) {
                    continue;
                }
                $this->t->insert('salary_components', [
                    'salary_structure_id' => $id, 'label' => Input::text($component, 'label', 100),
                    'kind' => Input::choice($component['kind'] ?? null, ['earning','deduction'], 'component type'),
                    'amount_minor' => Money::parse($component['amount'] ?? null, $this->t->scale()),
                ]);
            }
            $this->t->audit('salary.created', 'employee', $employee);
            return $id;
        });
    }
}
