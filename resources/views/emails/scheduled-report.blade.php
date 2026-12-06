<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: sans-serif; color: #1f2937; padding: 24px;">
    <h2 style="color: #166534;">{{ $subscription->name }}</h2>
    <p>Your scheduled {{ $subscription->report_type->getLabel() }} report is attached.</p>
    <p><strong>Frequency:</strong> {{ $subscription->frequency->getLabel() }}</p>
    <p><strong>Generated:</strong> {{ now()->format('d/m/Y H:i') }}</p>
    <p style="font-size: 12px; color: #6b7280;">This report was generated automatically by Elkris DFAS.</p>
</body>
</html>
