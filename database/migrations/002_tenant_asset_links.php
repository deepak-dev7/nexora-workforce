<?php
declare(strict_types=1);

return [
    ['departments','fk_departments_tenant_head','(organization_id,head_id)','employees(organization_id,id)'],
    ['employees','fk_employees_tenant_photo','(organization_id,photo_id)','files(organization_id,id)'],
    ['organizations','fk_organizations_tenant_logo','(id,logo_id)','files(organization_id,id)'],
    ['organization_settings','fk_settings_tenant_signature','(organization_id,signature_id)','files(organization_id,id)'],
];
