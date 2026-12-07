<?php
declare(strict_types=1);

function initials(string $name): string
{
    $words = preg_split('/\s+/u',trim($name));
    return mb_strtoupper(implode('', array_map(static fn($word)=>mb_substr($word,0,1),array_slice($words,0,2))));
}
function field(string $name,string $label,string $type = 'text',mixed $value = '',array $options = [],bool $required = true,array $attrs = []): void
{
    $attr = $required ? ' required' : '';
    foreach ($attrs as $key=>$item) {
        $attr .= ' ' . e($key) . '="' . e($item) . '"';
    }
    if ($type === 'bool') {
        echo '<label class="check-field"><input type="checkbox" name="' . e($name) . '" value="1"' . ($value ? ' checked' : '') . $attr . '><span>' . e($label) . '</span></label>';
        return;
    }
    if ($type === 'days') {
        echo '<fieldset class="field weekdays"><legend>' . e($label) . '</legend><div>';
        foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $i=>$day) {
            echo '<label><input type="checkbox" name="' . e($name) . '[]" value="' . ($i+1) . '"' . (in_array((string)($i+1),explode(',',(string)$value),true) ? ' checked':'') . '><span>' . $day . '</span></label>';
        }
        echo '</div></fieldset>';
        return;
    }
    echo '<label class="field"><span>' . e($label) . '</span>';
    if ($type === 'select') {
        echo '<select name="' . e($name) . '"' . $attr . '>';
        echo '<option value="">' . ($required ? 'Select an option' : 'Any / none') . '</option>';
        foreach ($options as $key=>$option) {
            echo '<option value="' . e($key) . '"' . ((string)$key === (string)$value ? ' selected' : '') . '>' . e($option) . '</option>';
        }
        echo '</select>';
    } elseif ($type === 'textarea') {
        echo '<textarea name="' . e($name) . '" rows="3"' . $attr . '>' . e($value) . '</textarea>';
    } else {
        echo '<input type="' . e($type) . '" name="' . e($name) . '"' . ($type === 'file' || $type === 'password' ? '' : ' value="' . e($value) . '"') . $attr . '>';
    }
    echo '</label>';
}

function page_heading(string $title,string $description = '',string $actions = '',string $eyebrow = ''): void
{
    echo '<div class="page-heading"><div>';
    if ($eyebrow !== '') { echo '<div class="eyebrow">' . e($eyebrow) . '</div>'; }
    echo '<h1>' . e($title) . '</h1>';
    if ($description !== '') { echo '<p>' . e($description) . '</p>'; }
    echo '</div><div class="actions">' . $actions . '</div></div>';
}

function btn(string $path,string $label,string $glyph = '',string $style = 'secondary'): string
{
    return '<a class="btn ' . e($style) . '" href="' . e($path) . '">' . ($glyph ? icon($glyph) : '') . e($label) . '</a>';
}

function open_button(string $dialog,string $label,string $glyph = '',string $style = 'secondary'): string
{
    return '<button type="button" class="btn ' . e($style) . '" data-open="' . e($dialog) . '">' . ($glyph ? icon($glyph) : '') . e($label) . '</button>';
}

function post_button(string $path,string $label,string $glyph = '',string $style = 'secondary',string $confirm = ''): string
{
    $attributes = $confirm ? ' data-confirm="' . e($confirm) . '"' : '';
    return '<form class="inline-form" method="post" action="' . e($path) . '"' . $attributes . '>' . csrf_field()
        . '<button class="btn ' . e($style) . '" type="submit">' . ($glyph ? icon($glyph) : '') . e($label) . '</button></form>';
}

function chip(string $status): string
{
    return '<span class="chip ' . e($status) . '"><i></i>' . e(status_label($status)) . '</span>';
}

function dialog_start(string $id,string $title): void
{
    echo '<dialog class="dialog" id="' . e($id) . '" aria-labelledby="' . e($id) . '-title"><div class="dialog-head"><h2 id="' . e($id) . '-title">' . e($title) . '</h2><button class="icon-btn" type="button" data-close aria-label="Close">' . icon('x') . '</button></div>';
}
function dialog_end(): void { echo '</dialog>'; }

function empty_state(string $title,string $glyph = 'inbox',string $body = ''): void
{
    echo '<div class="empty-state"><span class="feature-icon lavender">' . icon($glyph) . '</span><strong>' . e($title) . '</strong>'
        . ($body ? '<p>' . e($body) . '</p>' : '') . '</div>';
}

function paginate(string $path,int $page,int $pages,int $count): void
{
    $parameters = $_GET;
    echo '<div class="pagination"><span>' . number_format($count) . ' ' . ($count === 1 ? 'record' : 'records') . '</span><div class="actions">';
    if ($page > 1) { echo btn(route($path,['page'=>$page-1]+$parameters),'Previous','chevron-left'); }
    echo '<span>Page ' . $page . ' of ' . $pages . '</span>';
    if ($page < $pages) { echo btn(route($path,['page'=>$page+1]+$parameters),'Next','chevron-right'); }
    echo '</div></div>';
}

function range_filter(string $path,string $range,string $from,string $through): void
{
    echo '<form method="get" action="' . e($path) . '" class="range-filter" data-range-filter>';
    field('range','Date range','select',$range,['today'=>'Today','week'=>'Last 7 days','month'=>'Current month','previous'=>'Previous month','custom'=>'Custom range'],true,['aria-label'=>'Date range']);
    echo '<div class="range-dates" data-range-dates>';
    field('from','From','date',$from,[],false);
    field('through','Through','date',$through,[],false);
    echo '</div><button class="btn secondary" type="submit">' . icon('calendar-days') . '<span>Apply</span></button></form>';
}

function metric(string $label,string $value,string $glyph,string $tone,string $detail = '',string $url = ''): void
{
    echo '<article class="metric"><div class="metric-top"><span class="feature-icon ' . e($tone) . '">' . icon($glyph) . '</span>';
    if ($url) { echo '<a class="icon-btn metric-link" href="' . e($url) . '" aria-label="' . e($label) . '" title="' . e($label) . '">' . icon('arrow-up-right') . '</a>'; }
    echo '</div><div class="metric-label">' . e($label) . '</div><strong>' . e($value) . '</strong>';
    if ($detail) { echo '<p>' . e($detail) . '</p>'; }
    echo '</article>';
}

function chart_data(array $data): void
{
    echo '<template id="chart-data">' . e(json_encode($data,JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)) . '</template>';
}

function short_date(string $date): string { return date_label($date,'M j'); }
function show_date(Nexora\Repositories\Tenant $tenant,?string $date): string { return date_label($date,$tenant->settings['date_format']); }

function number_value(mixed $value): string { return is_numeric($value) ? number_format((float)$value,0) : '—'; }

function table_rows(array $rows,array $money = [],string $code = 'INR'): void
{
    if (!$rows) { empty_state('No records match these filters','list-filter'); return; }
    echo '<div class="table-wrap"><table><thead><tr>';
    foreach (array_keys($rows[0]) as $label) { echo '<th>' . e($label) . '</th>'; }
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $label=>$value) {
            echo '<td>' . e($value === null ? '—' : (in_array($label,$money,true) ? currency($code,$value) : ($label === 'Status' ? status_label((string)$value) : $value))) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}
