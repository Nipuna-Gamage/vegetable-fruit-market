<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $dataset['title'] }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            color: #1e293b;
            margin: 18px;
        }
        .header {
            border-bottom: 2px solid #047857;
            padding-bottom: 10px;
            margin-bottom: 16px;
        }
        .brand {
            font-size: 16px;
            font-weight: bold;
            color: #064e3b;
        }
        .subtitle {
            font-size: 11px;
            color: #475569;
            margin-top: 4px;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .summary-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 10px;
            background: #f8fafc;
        }
        .summary-label {
            font-weight: bold;
            color: #334155;
            width: 60%;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .data-table th {
            background: #047857;
            color: #ffffff;
            text-align: left;
            padding: 6px 8px;
            font-size: 10px;
            border: 1px solid #047857;
        }
        .data-table td {
            padding: 5px 8px;
            border: 1px solid #e2e8f0;
            font-size: 10px;
        }
        .data-table tr:nth-child(even) td {
            background: #f8fafc;
        }
        .footer {
            margin-top: 12px;
            font-size: 9px;
            color: #64748b;
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">Market Manager — {{ $dataset['title'] }}</div>
        <div class="subtitle">{{ $dataset['subtitle'] }} | Generated: {{ $generatedAt }}</div>
    </div>

    @if(!empty($dataset['summary']))
        <table class="summary-table">
            @foreach($dataset['summary'] as $label => $value)
                <tr>
                    <td class="summary-label">{{ $label }}</td>
                    <td>{{ $value }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @foreach($dataset['sheets'] as $sheet)
        <h3 style="margin: 10px 0 6px; font-size: 12px; color: #0f172a;">{{ $sheet['name'] }}</h3>
        <table class="data-table">
            <thead>
                <tr>
                    @foreach($sheet['headers'] as $header)
                        <th>{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($sheet['rows'] as $row)
                    <tr>
                        @foreach($row as $cell)
                            <td>{{ is_float($cell) ? number_format($cell, 2) : $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ max(1, count($sheet['headers'])) }}" style="text-align:center; color:#64748b;">
                            No records found for this period.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endforeach

    <div class="footer">
        Vegetable & Fruit Market Management System
    </div>
</body>
</html>
