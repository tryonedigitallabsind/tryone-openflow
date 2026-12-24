<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>TRYONE OpenFlow</title>
    <link rel="icon" href="/logo.webp">
    <link rel="stylesheet" href="/app/app.css?v={{ @filemtime(public_path('app/app.css')) }}">
</head>
<body>
    <div id="root"></div>
    <script type="module" src="/app/app.js?v={{ @filemtime(public_path('app/app.js')) }}"></script>
</body>
</html>
