<?php
declare(strict_types=1);
namespace Nexora\Controllers;

use Nexora\Http\Application;
use Nexora\Policies\Access;
use Nexora\Repositories\Tenant;
use Nexora\Services\Catalog;

abstract class Controller
{
    protected readonly Access $a;
    protected readonly Tenant $t;
    protected readonly Catalog $catalog;

    public function __construct(protected readonly Application $app)
    {
        $this->a = $app->access;
        $this->t = $this->a->tenant;
        $this->catalog = new Catalog($this->a);
    }

    protected function page(string $view,string $title,array $data = [],string $section = ''): void
    {
        $this->app->page($view,$title,$data + ['t'=>$this->t,'a'=>$this->a],$section);
    }
}
