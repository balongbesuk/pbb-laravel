<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title inertia>PBB Manager</title>
@viteReactRefresh
@vite(['resources/css/app.css','resources/js/app.jsx'])
@inertiaHead
</head>
<body class="antialiased">@inertia</body>
</html>
