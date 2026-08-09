@extends('reports.layout')

@section('content')
    <p style="margin: 0 0 10px; font-size: 12px;">
        <strong>{{ $data['run']['period_label'] }}</strong>
        &mdash; {{ $data['run']['employee_count'] }} employee(s),
        status {{ strtoupper($data['run']['status']) }}
    </p>

    <table>
        <tr>
            <th>Employee ID</th>
            <th>Name</th>
            <th>Designation</th>
            <th>Basic</th>
            <th>Allowances</th>
            <th>Gross</th>
            <th>Deductions</th>
            <th>Net</th>
        </tr>
        @foreach ($data['rows'] as $row)
            <tr>
                <td>{{ $row['employee_uid'] }}</td>
                <td>{{ $row['name'] }}</td>
                <td>{{ $row['designation'] ?? '-' }}</td>
                <td class="text-center">{{ number_format($row['basic_salary'], 2) }}</td>
                <td class="text-center">{{ number_format($row['allowance_total'], 2) }}</td>
                <td class="text-center">{{ number_format($row['gross_salary'], 2) }}</td>
                <td class="text-center">{{ number_format($row['deduction_total'], 2) }}</td>
                <td class="text-center">{{ number_format($row['net_salary'], 2) }}</td>
            </tr>
        @endforeach
        <tr>
            <td colspan="5"><strong>Total</strong></td>
            <td class="text-center"><strong>{{ number_format($data['run']['total_gross'], 2) }}</strong></td>
            <td class="text-center"><strong>{{ number_format($data['run']['total_deductions'], 2) }}</strong></td>
            <td class="text-center"><strong>{{ number_format($data['run']['total_net'], 2) }}</strong></td>
        </tr>
    </table>
@endsection
