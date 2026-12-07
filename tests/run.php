<?php
declare(strict_types=1);

use Nexora\Domain\{Input,Money};
use Nexora\Http\Problem;
use Nexora\Policies\Access;
use Nexora\Services\Billing;

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/app/Http/helpers.php';

function assertSameValue(mixed $expected,mixed $actual,string $name): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($name . ' — expected ' . var_export($expected,true) . ', received ' . var_export($actual,true));
    }
}

function expectProblem(callable $callback,string $name): void
{
    try { $callback(); } catch (Problem) { return; }
    throw new RuntimeException("$name did not reject the input");
}

assertSameValue(1059,Money::parse('10.59'),'Parse minor units');
assertSameValue(120,Money::parse('120',0),'Parse zero-decimal currency');
assertSameValue('0.05',Money::decimal(5),'Render leading zero');
assertSameValue('-0.05',Money::decimal(-5),'Render negative minor units');
assertSameValue(1,Money::ratio(1,2),'Round exactly half up');
assertSameValue(99999999999,Money::ratio([99999999999,100000000,10000],1000000000000),'Large integer calculation');
assertSameValue(['subtotal_minor'=>2515,'tax_minor'=>453,'total_minor'=>2968],Billing::lineAmounts(2500,1059,500,1800),'Discounted line with tax');
expectProblem(static fn()=>Money::parse('1e3'),'Reject exponent input');
expectProblem(static fn()=>Money::parse('1.001'),'Reject fractional minor units');
expectProblem(static fn()=>Input::date('2026-02-29'),'Reject rolled dates');
expectProblem(static fn()=>Input::integer('12.1',1,30,'Count'),'Reject decimal count');
assertSameValue('1,4,7',Input::workdays(['7','1','1','4']),'Normalize workdays');
assertSameValue(false,in_array('payroll.approve',Access::grants('hr'),true),'HR cannot approve payroll');
assertSameValue(true,in_array('payroll.approve',Access::grants('admin'),true),'Administrators can approve payroll');
echo "14 domain checks passed.\n";

if (getenv('NEXORA_TEST_URL')) {
    require __DIR__ . '/http.php';
}
