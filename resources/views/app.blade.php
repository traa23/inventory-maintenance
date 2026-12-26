<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title inertia>Inventory Maintenance</title>
    <link rel="icon" type="image/png" href="/images/logo.png">
    <script>
        // Sebelum CSS dimuat, supaya mode gelap tidak berkedip putih
        try {
            document.documentElement.classList.toggle('dark', localStorage.getItem('theme') === 'dark');
        } catch {}
    </script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/inertia.jsx'])
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
