<?php
declare(strict_types=1);
namespace Nexora\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Nexora\Domain\Money;
use Nexora\Http\Problem;
use Nexora\Repositories\Tenant;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class Export
{
    public function __construct(private readonly Tenant $t) {}

    public function renderPdf(string $template, array $vars): string
    {
        ob_start();
        try {
            view_file($template, $vars);
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 87,$canvas->get_height() - 23,
            '{PAGE_NUM} / {PAGE_COUNT}',$pdf->getFontMetrics()->getFont('DejaVu Sans'),8,[0.32,0.38,0.47]);
        return $pdf->output();
    }

    public function pdf(string $filename, string $template, array $vars): never
    {
        self::send($filename . '.pdf','application/pdf',$this->renderPdf($template,$vars));
    }

    public static function send(string $filename, string $mime, string $data): never
    {
        header('Content-Type: ' . $mime);
        header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($filename));
        header('Content-Length: ' . strlen($data));
        echo $data;
        exit;
    }

    public function report(string $key, array $data, string $type): never
    {
        if (count($data['rows']) > 10000) {
            throw new Problem('Narrow the filters to export up to 10,000 report rows.');
        }
        if ($type === 'pdf') {
            if (count($data['rows']) > 500) {
                throw new Problem('Filter the report to 500 rows before exporting PDF.');
            }
            $this->pdf($key,'pdf/report',$data + ['organization'=>$this->t->org,'code'=>$this->t->currency()]);
        }
        if ($type === 'xlsx') {
            $this->workbook($key, [$data['title'] => $data]);
        }
        if ($type !== 'csv') {
            throw new Problem('Select a supported export format.');
        }
        $stream = fopen('php://temp','w+');
        fwrite($stream, "\xEF\xBB\xBF");
        if ($data['rows']) {
            fputcsv($stream, array_keys($data['rows'][0]), ',', '"', '');
            foreach ($data['rows'] as $row) {
                foreach ($row as $label => &$value) {
                    if ($value !== null && in_array($label, $data['money'], true)) {
                        $value = Money::decimal((int) $value, $this->t->scale());
                    } elseif (is_string($value) && preg_match('/^(?:[\x00-\x20]*[=+@-]|[\t\r\n])/', $value)) {
                        $value = "'" . $value;
                    }
                }
                unset($value);
                fputcsv($stream,$row,',','"','');
            }
        }
        rewind($stream);
        self::send($key . '.csv','text/csv; charset=UTF-8',stream_get_contents($stream));
    }

    public function workbook(string $filename, array $sheets): never
    {
        $book = new Spreadsheet();
        $index = 0;
        foreach ($sheets as $name => $data) {
            $sheet = $index++ === 0 ? $book->getActiveSheet() : $book->createSheet();
            $sheet->setTitle(mb_substr($name,0,31));
            $sheet->setCellValueExplicit('A1',$this->t->org['name'],DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('A2',$data['title'],DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('A3',$data['from'] . ' to ' . $data['through'] . '  ·  Generated ' . $this->t->today(),DataType::TYPE_STRING);
            $sheet->getStyle('A1:A2')->getFont()->setBold(true);
            $rows = $data['rows'];
            $headers = $rows ? array_keys($rows[0]) : ($data['columns'] ?? ['Result']);
            $last = Coordinate::stringFromColumnIndex(count($headers));
            $sheet->fromArray($headers,null,'A5');
            $sheet->getStyle("A5:{$last}5")->applyFromArray(['font'=>['bold'=>true,'color'=>['rgb'=>'FFFFFF']],
                'fill'=>['fillType'=>'solid','startColor'=>['rgb'=>'312E81']]]);
            $sheet->freezePane('B6');
            $totals = [];
            $rowIndex = 6;
            foreach ($rows as $row) {
                foreach (array_values($row) as $col => $v) {
                    $cell = Coordinate::stringFromColumnIndex($col + 1) . $rowIndex;
                    $label = $headers[$col];
                    if ($v !== null && in_array($label,$data['money'],true)) {
                        $sheet->setCellValueExplicit($cell, Money::decimal((int) $v,$this->t->scale()), DataType::TYPE_NUMERIC);
                        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('"' . $this->t->currency() . ' " #,##0' . ($this->t->scale() ? '.00' : ''));
                        $totals[$col] = ($totals[$col] ?? 0) + (int) $v;
                    } elseif (is_int($v) || is_float($v)) {
                        $sheet->setCellValueExplicit($cell,$v,DataType::TYPE_NUMERIC);
                    } elseif (is_string($v) && in_array($label,['Date','Joined','Period','Paid on','From','Through'],true) && preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)) {
                        $sheet->setCellValueExplicit($cell,Date::PHPToExcel(new \DateTimeImmutable($v)),DataType::TYPE_NUMERIC);
                        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('yyyy-mm-dd');
                    } else {
                        $sheet->setCellValueExplicit($cell,(string) $v,DataType::TYPE_STRING);
                    }
                }
                $rowIndex++;
            }
            if ($totals) {
                $sheet->setCellValueExplicit('A' . $rowIndex,'Total',DataType::TYPE_STRING);
                foreach ($totals as $col => $sum) {
                    $cell = Coordinate::stringFromColumnIndex($col + 1) . $rowIndex;
                    $sheet->setCellValueExplicit($cell,Money::decimal($sum,$this->t->scale()),DataType::TYPE_NUMERIC);
                    $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('"' . $this->t->currency() . ' " #,##0' . ($this->t->scale() ? '.00' : ''));
                }
                $sheet->getStyle("A$rowIndex:$last$rowIndex")->getFont()->setBold(true);
            }
            foreach (array_keys($headers) as $col) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col + 1))->setAutoSize(true);
            }
            if ($rows) {
                $sheet->setAutoFilter("A5:$last" . (5 + count($rows)));
            }
        }
        $book->setActiveSheetIndex(0);
        $writer = new Xlsx($book);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($filename . '.xlsx'));
        $writer->save('php://output');
        exit;
    }
}
