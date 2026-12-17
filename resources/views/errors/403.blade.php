<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Denied</title>
    <style>
        body {
            margin: 0;
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            background: #f4f6f8;
            color: #1f2937;
            display: grid;
            place-items: center;
            min-height: 100vh;
        }
        .card {
            width: min(560px, 92vw);
            background: #ffffff;
            border-radius: 12px;
            padding: 32px;
            box-shadow: 0 8px 30px rgba(15, 23, 42, 0.08);
            text-align: center;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 56px;
            height: 56px;
            margin-bottom: 18px;
            border-radius: 999px;
            background: #fef2f2;
            color: #b91c1c;
            font-size: 1.6rem;
            font-weight: 700;
        }
        h1 {
            margin: 0 0 12px;
            font-size: 1.5rem;
        }
        p {
            margin: 0;
            line-height: 1.5;
            color: #4b5563;
        }
        .actions {
            margin-top: 24px;
        }
        a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 18px;
            border-radius: 8px;
            background: #1f2937;
            color: #ffffff;
            font-weight: 600;
            text-decoration: none;
        }
        a:hover {
            background: #111827;
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="badge" aria-hidden="true">!</div>
        <h1>Access denied</h1>
        <p>{{ $exception?->getMessage() ?: 'You do not have permission to access this page.' }}</p>
        <div class="actions">
            <a href="{{ url('/admin/login') }}">Back to sign in</a>
        </div>
    </main>
</body>
</html>
