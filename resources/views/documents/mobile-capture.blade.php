<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
    <title>Scan Document · {{ $company->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 20px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
        }
        .card {
            max-width: 440px;
            margin: 12px auto;
            background: #ffffff;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
            overflow: hidden;
        }
        .header {
            background: #0f766e;
            color: #ffffff;
            padding: 22px 20px;
        }
        .header small {
            display: block;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            font-size: 11px;
            opacity: 0.85;
        }
        .header h1 {
            margin: 6px 0 4px;
            font-size: 20px;
        }
        .header p {
            margin: 0;
            font-size: 13px;
            opacity: 0.9;
        }
        .body {
            padding: 22px 20px;
        }
        .alert-success {
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
            padding: 14px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-size: 13.5px;
        }
        .alert-error {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #991b1b;
            padding: 14px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-size: 13px;
        }
        .capture-box {
            border: 2px dashed #94a3b8;
            border-radius: 12px;
            padding: 26px 16px;
            text-align: center;
            background: #f8fafc;
            margin-bottom: 16px;
        }
        .capture-box input[type="file"] {
            width: 100%;
            font-size: 14px;
            margin-top: 12px;
        }
        .btn {
            display: block;
            width: 100%;
            border: 0;
            border-radius: 10px;
            background: #0f766e;
            color: #ffffff;
            padding: 14px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn:disabled { opacity: 0.6; }
        .hint {
            margin-top: 14px;
            font-size: 12px;
            color: #64748b;
            text-align: center;
            line-height: 1.5;
        }
    </style>
</head>
<body>
<div class="card">
    <div class="header">
        <small>Betterlink One Mobile Document Scanner</small>
        <h1>{{ $company->name }}</h1>
        <p>Uploading to {{ $user->name }}'s Document Inbox</p>
    </div>
    <div class="body">
        @if(session('captured'))
            <div class="alert-success">
                <strong>Document sent to Betterlink One!</strong><br>
                Detected: <strong>{{ session('captured.detected_type') }}</strong> ({{ number_format((float) session('captured.confidence'), 0) }}% confidence)<br>
                Title: {{ session('captured.title') }}
            </div>
        @endif

        @if($errors->any())
            <div class="alert-error">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ $postUrl }}" enctype="multipart/form-data" onsubmit="this.querySelector('button').disabled=true; this.querySelector('button').innerText='Scanning & identifying...';">
            @csrf
            <div class="capture-box">
                <div style="font-size: 32px; margin-bottom: 6px;">📷</div>
                <div style="font-weight: 600; font-size: 14px;">Take a photo or choose a PDF</div>
                <div style="font-size: 12px; color: #64748b; margin-top: 4px;">Invoices, receipts, tenders, or compliance certificates</div>
                <input type="file" name="file" accept="image/*,application/pdf" capture="environment" required>
            </div>
            <button type="submit" class="btn">Upload & Auto-Identify</button>
        </form>

        <p class="hint">
            Once uploaded, return to your desktop Betterlink One Document Inbox to review and approve posting.
        </p>
    </div>
</div>
</body>
</html>
