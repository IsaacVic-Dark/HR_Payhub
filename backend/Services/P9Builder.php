<?php

namespace App\Services;

/**
 * Builds a KRA P9A card from finalized payruns.
 * It reports what payroll applied; it never re-taxes a payrun.
 */
class P9Builder
{
    private const PENSION_CAP_NEW = 30000; // 2025 card onwards
    private const PENSION_CAP_OLD = 20000;

    private const SUMS = ['a', 'b', 'c', 'd', 'e1', 'e2', 'e3', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o'];

    public static function layoutFor(int $year): string
    {
        return $year >= 2025 ? '2025' : 'legacy';
    }

    /**
     * Statutory figures of one payrun_details row. Rows processed before the
     * columns were saved are recovered from their payrun_deductions lines.
     */
    public static function statutory(object $row): array
    {
        $keys = ['nssf', 'shif', 'housing_levy', 'taxable_income', 'tax_before_relief', 'personal_relief', 'paye'];
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = (float) ($row->$k ?? 0);
        }
        $out['missing'] = false;

        if (array_filter(array_intersect_key($out, array_flip($keys)))) {
            return $out;
        }

        $earnings = 0.0;
        foreach (['basic_salary', 'overtime_amount', 'bonus_amount', 'commission_amount', 'taxable_reimbursement', 'taxable_allowance'] as $k) {
            $earnings += (float) ($row->$k ?? 0);
        }
        if ($earnings <= 0) {
            return $out;
        }

        $detailId = (int) ($row->payrun_detail_id ?? $row->id);
        $lines = DB::raw(
            "SELECT oc.name, oc.config_type, pd.amount
               FROM payrun_deductions pd
               JOIN organization_configs oc ON oc.id = pd.config_id
              WHERE pd.payrun_detail_id = :id",
            [':id' => $detailId]
        );

        $tax = [];
        $allDeductions = 0.0;
        foreach ($lines as $line) {
            if ($line->config_type === 'tax') {
                $tax[$line->name] = (float) $line->amount;
            }
            if ($line->name !== 'Personal Relief') {
                $allDeductions += (float) $line->amount;
            }
        }

        if (!isset($tax['NSSF Rate'], $tax['SHIF Rate'], $tax['Housing Levy Rate'])) {
            $out['missing'] = true;
            return $out;
        }

        $out['nssf']            = $tax['NSSF Rate'];
        $out['shif']            = $tax['SHIF Rate'];
        $out['housing_levy']    = $tax['Housing Levy Rate'];
        $out['personal_relief'] = $tax['Personal Relief'] ?? 0.0;
        $out['paye']            = $tax['PAYE']
            ?? max(0.0, round((float) $row->total_deductions - $allDeductions, 2));

        if ($out['paye'] > 0) {
            $out['tax_before_relief'] = round($out['paye'] + $out['personal_relief'], 2);
            $out['taxable_income']    = self::taxableFromTax($out['tax_before_relief']);
        } else {
            $out['taxable_income']    = max(0.0, $earnings - $out['nssf'] - $out['shif'] - $out['housing_levy']);
            $out['tax_before_relief'] = round(calculateProgressiveTax($out['taxable_income']), 2);
        }

        return $out;
    }

    /** Inverse of the PAYE bands. */
    private static function taxableFromTax(float $tax): float
    {
        $taxable = 0.0;
        foreach ([[24000, 0.10], [8333, 0.25], [467667, 0.30], [300000, 0.325], [PHP_INT_MAX, 0.35]] as [$width, $rate]) {
            $inBand = min($tax / $rate, $width);
            $taxable += $inBand;
            $tax -= $inBand * $rate;
            if ($tax <= 0.000001) break;
        }
        return round($taxable, 2);
    }

    /** Full card data, or null when the employee is not in this organisation. */
    public static function build(int $orgId, int $employeeId, int $year): ?array
    {
        $who = DB::raw(
            "SELECT e.id, e.employee_number, e.firstname, e.middlename, e.surname,
                    ep.kra_pin AS employee_pin,
                    o.name AS employer_name, o.kra_pin AS employer_pin
               FROM employees e
               JOIN organizations o ON o.id = e.organization_id
               LEFT JOIN employee_profiles ep ON ep.employee_id = e.id
              WHERE e.id = :emp AND e.organization_id = :org
              LIMIT 1",
            [':emp' => $employeeId, ':org' => $orgId]
        );
        if (empty($who)) return null;
        $who = $who[0];

        $rows = DB::raw(
            "SELECT pd.*, pd.id AS payrun_detail_id,
                    pr.payrun_name, pr.payrun_type,
                    COALESCE(pr.payment_date, pr.pay_period_end) AS paid_on
               FROM payrun_details pd
               JOIN payruns pr ON pr.id = pd.payrun_id
              WHERE pr.organization_id = :org
                AND pd.employee_id = :emp
                AND pr.status = 'finalized'
                AND pr.deleted_at IS NULL
                AND YEAR(COALESCE(pr.payment_date, pr.pay_period_end)) = :yr
              ORDER BY paid_on, pr.id",
            [':org' => $orgId, ':emp' => $employeeId, ':yr' => $year]
        );

        $layout = self::layoutFor($year);
        $cap = $layout === '2025' ? self::PENSION_CAP_NEW : self::PENSION_CAP_OLD;

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = array_fill_keys(self::SUMS, 0.0) + [
                'month' => $m,
                'month_name' => date('F', mktime(0, 0, 0, $m, 1, $year)),
                'payruns' => [],
            ];
        }

        $warnings = [];
        foreach ($rows as $row) {
            $m = (int) date('n', strtotime($row->paid_on));
            $s = self::statutory($row);
            if ($s['missing']) {
                $warnings[] = "Statutory figures were not recorded for {$row->payrun_name}.";
            }

            // D = chargeable pay + statutory deductions, so reimbursements that
            // are not taxed and advance payouts stay off the card.
            $gross = $s['taxable_income'] + $s['nssf'] + $s['shif'] + $s['housing_levy'];

            $months[$m]['a'] += (float) $row->basic_salary;
            $months[$m]['d'] += $gross;
            $months[$m]['e2'] += $s['nssf'];
            $months[$m]['f'] += $s['housing_levy'];
            $months[$m]['g'] += $s['shif'];
            $months[$m]['k'] += $s['taxable_income'];
            $months[$m]['l'] += $s['tax_before_relief'];
            $months[$m]['o'] += $s['paye'];

            $months[$m]['payruns'][] = [
                'payrun_id' => (int) $row->payrun_id,
                'name' => $row->payrun_name,
                'type' => $row->payrun_type,
                'paid_on' => $row->paid_on,
                'gross' => round($gross, 2),
                'nssf' => round($s['nssf'], 2),
                'shif' => round($s['shif'], 2),
                'housing_levy' => round($s['housing_levy'], 2),
                'taxable' => round($s['taxable_income'], 2),
                'paye' => round($s['paye'], 2),
            ];
        }

        $totals = array_fill_keys(self::SUMS, 0.0);
        foreach ($months as &$line) {
            if ($line['payruns']) {
                $line['e1'] = 0.30 * $line['a'];
                $line['e3'] = $cap;
                $retirement = max(0.0, min($line['e1'], $line['e2'], $line['e3']));
                // Old card: G = allowable retirement contribution. 2025 card: J = all deductions.
                $line['j'] = $layout === '2025' ? $retirement + $line['f'] + $line['g'] : $retirement;
                // Relief actually used = tax charged less PAYE deducted.
                $line['m'] = max(0.0, $line['l'] - $line['o']);
            }
            foreach (self::SUMS as $k) {
                $line[$k] = round($line[$k], 2);
                $totals[$k] += $line[$k];
            }
        }
        unset($line);

        return [
            'year' => $year,
            'layout' => $layout,
            'employee' => [
                'id' => (int) $who->id,
                'number' => $who->employee_number,
                'main_name' => $who->surname,
                'other_names' => trim($who->firstname . ' ' . $who->middlename),
                'pin' => $who->employee_pin,
            ],
            'employer' => ['name' => $who->employer_name, 'pin' => $who->employer_pin],
            'months' => array_values($months),
            'totals' => array_map(fn($v) => round($v, 2), $totals),
            'has_data' => !empty($rows),
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /** Branding from the organisation's active 'p9' document template, if any. */
    public static function branding(int $orgId): array
    {
        $rows = DB::raw(
            "SELECT t.id, t.active_version_id, t.header_logo_url, t.primary_color, t.footer_text, o.logo_url
               FROM organizations o
               LEFT JOIN document_templates t
                 ON t.organization_id = o.id AND t.template_type = 'p9' AND t.status = 'active'
              WHERE o.id = :org
              ORDER BY t.is_default DESC, t.id DESC
              LIMIT 1",
            [':org' => $orgId]
        );
        $t = $rows[0] ?? null;
        $color = $t->primary_color ?? '';

        return [
            'template_id' => $t->id ?? null,
            'version_id' => $t->active_version_id ?? null,
            'logo' => $t ? \App\Services\Templates\LogoResolver::dataUri($t->header_logo_url, $t->logo_url) : null,
            'color' => preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : '#000000',
            'footer' => $t->footer_text ?? '',
        ];
    }

    /** One HTML document used by both the on-screen preview and the PDF. */
    public static function html(array $card, array $brand, ?string $note = null): string
    {
        $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $n = fn($v) => $v == 0 ? '' : number_format((float) $v, 2);
        $new = $card['layout'] === '2025';

        // [data key, heading, column letter]
        $cols = [
            ['a', 'Basic Salary', 'A'], ['b', 'Benefits Non Cash', 'B'],
            ['c', 'Value of Quarters', 'C'], ['d', 'Total Gross Pay', 'D'],
            ['e1', '30% of A', 'E1'], ['e2', 'Actual', 'E2'], ['e3', 'Fixed', 'E3'],
        ];
        $cols = array_merge($cols, $new ? [
            ['f', 'Affordable Housing Levy', 'F'], ['g', 'Social Health Insurance Fund', 'G'],
            ['h', 'Post Retirement Medical Fund', 'H'], ['i', 'Owner Occupied Interest', 'I'],
            ['j', 'Total Deductions (lower of E + F to I)', 'J'], ['k', 'Chargeable Pay (D-J)', 'K'],
            ['l', 'Tax Charged', 'L'], ['m', 'Personal Relief', 'M'],
            ['n', 'Insurance Relief', 'N'], ['o', 'PAYE Tax (L-M-N)', 'O'],
        ] : [
            ['i', 'Owner-Occupied Interest', 'F'], ['j', 'Retirement Contribution &amp; Owner Occupied Interest', 'G'],
            ['k', 'Chargeable Pay', 'H'], ['l', 'Tax Charged', 'J'],
            ['m', 'Personal Relief', 'K'], ['n', 'Insurance Relief', ''], ['o', 'PAYE Tax (J-K)', 'L'],
        ]);

        $head1 = '';
        $head2 = '';
        foreach ($cols as [$key, $label]) {
            if ($key === 'e1') {
                $head1 .= '<th colspan="3">Defined Contribution Retirement Scheme</th>';
            }
            if ($key[0] === 'e') {
                $head2 .= "<th>$label</th>";
            } else {
                $head1 .= "<th rowspan=\"2\">$label</th>";
            }
        }
        $letters = '';
        foreach ($cols as $c) {
            $letters .= "<th>{$c[2]}</th>";
        }

        $body = '';
        foreach ($card['months'] as $line) {
            $body .= '<tr><td class="month">' . $e($line['month_name']) . '</td>';
            foreach ($cols as [$key]) {
                $body .= '<td>' . $n($line[$key]) . '</td>';
            }
            $body .= '</tr>';
        }
        $body .= '<tr class="total"><td class="month">Totals</td>';
        foreach ($cols as [$key]) {
            $body .= '<td>' . ($key === 'e1' || $key === 'e3' ? '' : $n($card['totals'][$key])) . '</td>';
        }
        $body .= '</tr>';

        $emp = $card['employee'];
        $logo = $brand['logo'] ? '<img src="' . $e($brand['logo']) . '" style="height:34px">' : '';
        $appendix = $new ? 'P9A' : 'APPENDIX 2A';
        $noteHtml = $note ? '<p class="note">' . $e($note) . '</p>' : '';
        $interestCap = $new ? '30,000' : '25,000';
        if (!$new && $card['year'] <= 2018) $interestCap = '12,500';
        $color = $brand['color'];
        $footer = $e($brand['footer']);
        $k = number_format($card['totals']['k'], 2);
        $o = number_format($card['totals']['o'], 2);

        return <<<HTML
<!DOCTYPE html><html><head><meta charset="utf-8"><style>
@page { size: A4 landscape; margin: 8mm; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: 7px; color: #000; background: #fff; margin: 0; padding: 4px; }
h1 { font-size: 10px; text-align: center; margin: 0 0 6px; color: $color; line-height: 1.5; }
table { width: 100%; border-collapse: collapse; }
.id td { border: 0; padding: 2px 0; font-size: 8px; text-align: left; }
.card th, .card td { border: 0.6px solid #000; padding: 2px; text-align: right; }
.card th { text-align: center; vertical-align: top; }
.card td.month { text-align: left; font-weight: bold; }
.card tr.total td { font-weight: bold; }
.note { font-weight: bold; text-align: center; }
</style></head><body>
<table class="id"><tr><td style="width:25%"><b>$appendix</b> $logo</td>
<td style="width:50%"><h1>KENYA REVENUE AUTHORITY<br>DOMESTIC TAXES DEPARTMENT<br>TAX DEDUCTION CARD YEAR {$card['year']}</h1></td><td></td></tr></table>
$noteHtml
<table class="id">
<tr><td style="width:65%">Employer's Name: <b>{$e($card['employer']['name'])}</b></td><td>Employer's PIN: <b>{$e($card['employer']['pin'])}</b></td></tr>
<tr><td>Employee's Main Name: <b>{$e($emp['main_name'])}</b></td><td>Payroll No: <b>{$e($emp['number'])}</b></td></tr>
<tr><td>Employee's Other Names: <b>{$e($emp['other_names'])}</b></td><td>Employee's PIN: <b>{$e($emp['pin'])}</b></td></tr>
</table>
<table class="card"><thead><tr><th rowspan="3">Month<br><br>Kshs.</th>$head1</tr><tr>$head2</tr><tr>$letters</tr></thead><tbody>$body</tbody></table>
<p><b>To be completed by Employer at end of year</b></p>
<p><b>TOTAL CHARGEABLE PAY Kshs. $k &nbsp;&nbsp;&nbsp; TOTAL TAX Kshs. $o</b></p>
<p><b>IMPORTANT</b><br>
1. Use P9A (a) for all liable employees and where a director or employee received benefits in addition to cash emoluments; (b) where an employee is eligible for deduction on owner occupier interest.<br>
2. Deductible interest in respect of any month must not exceed Kshs. $interestCap.<br>
Attach (i) a photostat copy of the interest certificate and statement of account from the financial institution, (ii) the declaration duly signed by the employee.</p>
<p>$footer</p>
</body></html>
HTML;
    }

    public static function pdf(string $html): string
    {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        return $dompdf->output();
    }
}
