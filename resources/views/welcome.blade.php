<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Healthcare ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen items-center justify-center bg-base-200 p-4">
    <main class="card w-full max-w-lg border border-base-300 bg-base-100 shadow-sm">
        <div class="card-body items-start gap-4">
            <div><h1 class="text-2xl font-semibold">Healthcare ERP</h1><p class="mt-2 text-base-content/75">Sistem manajemen layanan kesehatan.</p></div>
            <a href="{{ url('/login') }}" class="btn btn-primary">Masuk</a>
        </div>
    </main>
</body>
</html>
