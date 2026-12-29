@extends('pdf.layout')

@php
    use App\Support\Payroll\Money;
    use Carbon\CarbonImmutable;

    $date = fn (string $value) => CarbonImmutable::parse($value)->format('j M Y');
    $rate = ['monthly' => 'a month', 'daily' => 'a day', 'hourly' => 'an hour'][$payslip['employee']['salary_type']];
    $numbers = array_filter([
        'TIN' => $payslip['employee']['numbers']['tin'] ?? null,
        'SSS' => $payslip['employee']['numbers']['sss_number'] ?? null,
        'PhilHealth' => $payslip['employee']['numbers']['philhealth_number'] ?? null,
        'Pag-IBIG' => $payslip['employee']['numbers']['pagibig_number'] ?? null,
    ]);
    $year = $payslip['year_to_date'];
@endphp

@section('title', $payslip['title'].' '.$payslip['employee']['name'])
@section('footer', $payslip['company']['name'])

@section('styles')
    .half { width: 50%; }
    .net { margin-top: 12pt; border: 1pt solid #b8892b; }
    .net td { padding: 8pt; border: 0; }
    .net .amount { font-size: 15pt; font-weight: bold; }
@endsection

@section('content')
    <table class="plain"><tr>
        <td class="half">
            <h1>{{ $payslip['company']['trade_name'] ?: $payslip['company']['name'] }}</h1>
            <p class="muted">{{ $payslip['company']['address'] }}</p>
        </td>
        <td class="right">
            <h1>{{ $payslip['title'] }}</h1>
            <p class="muted">{{ $date($payslip['period']['start']) }} to {{ $date($payslip['period']['end']) }}</p>
            <p class="muted">Payday {{ $date($payslip['payday']) }}</p>
        </td>
    </tr></table>
    <div class="rule"></div>

    <table class="plain"><tr>
        <td class="half">
            <strong>{{ $payslip['employee']['name'] }}</strong><br>
            {{ $payslip['employee']['number'] }}<br>
            {{ implode(', ', array_filter([$payslip['employee']['position'], $payslip['employee']['department']])) }}
        </td>
        <td>
            Rate: {{ Money::format($payslip['employee']['rate']) }} {{ $rate }}<br>
            @foreach ($numbers as $label => $number)
                {{ $label }}: {{ $number }}<br>
            @endforeach
        </td>
    </tr></table>

    @foreach ([
        ['Earnings', 'earnings', 'Gross pay', 'gross'],
        ['Deductions', 'deductions', 'Total deductions', 'deductions'],
        ['Contributions and tax', 'contributions', 'Total contributions and tax', 'contributions'],
    ] as [$title, $key, $total, $totalKey])
        @continue($payslip[$key] === [])
        <h2>{{ $title }}</h2>
        <table>
            @foreach ($payslip[$key] as $line)
                <tr>
                    <td class="half">{{ $line['label'] }}</td>
                    <td class="muted">{{ $line['detail'] }}</td>
                    <td class="right">{{ Money::format($line['amount']) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="2">{{ $total }}</td>
                <td class="right">{{ Money::format($payslip['totals'][$totalKey]) }}</td>
            </tr>
        </table>
    @endforeach

    <table class="net"><tr>
        <td><strong>Net pay</strong></td>
        <td class="right amount">{{ Money::format($payslip['totals']['net']) }}</td>
    </tr></table>

    @if ($year)
        <h2>Year to date, {{ $payslip['year'] }}</h2>
        <table>
            <tr>
                <th>Gross pay</th><th>Taxable pay</th><th>Withholding tax</th><th>SSS and MPF</th><th>PhilHealth</th><th>Pag-IBIG</th><th class="right">Net pay</th>
            </tr>
            <tr>
                <td>{{ Money::format($year['gross']) }}</td>
                <td>{{ Money::format($year['taxable']) }}</td>
                <td>{{ Money::format($year['withholding_tax']) }}</td>
                <td>{{ Money::format(bcadd($year['sss_employee'], $year['mpf_employee'], 2)) }}</td>
                <td>{{ Money::format($year['philhealth_employee']) }}</td>
                <td>{{ Money::format($year['pagibig_employee']) }}</td>
                <td class="right">{{ Money::format($year['net']) }}</td>
            </tr>
        </table>
    @endif

    @unless ($payslip['is_thirteenth_month'])
        <p class="muted" style="margin-top: 10pt">
            Paid by the employer for this period: SSS with EC {{ Money::format($payslip['employer']['sss']) }},
            MPF {{ Money::format($payslip['employer']['mpf']) }},
            PhilHealth {{ Money::format($payslip['employer']['philhealth']) }},
            Pag-IBIG {{ Money::format($payslip['employer']['pagibig']) }}.
        </p>
    @endunless
@endsection
