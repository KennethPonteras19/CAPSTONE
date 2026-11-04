<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>POS System</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    @include('partials.admin-sidebar-assets')
</head>
<body class="admin-workspace dashboard-theme">

@include('partials.admin-sidebar')

<div class="main">
    @yield('content')
</div>

</body>
</html>