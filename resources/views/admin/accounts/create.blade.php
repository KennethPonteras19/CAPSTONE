
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Account | TMTA POS</title>

    <link rel="stylesheet" href="{{ asset('css/addaccount.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="{{ asset('css/account-create.css') }}">

    @include('partials.password-toggle-assets')
    @include('admin.partials.assets')
</head>

<body class="admin-workspace dashboard-theme">

    <div class="layout">

        @include('partials.workspace.sidebar')

        <main class="main-content admin-page">
            <x-admin-page-header title="Create Account" subtitle="Set up a new account for the Admin or Staff workspace." />

            @moduleRoute('admin', 'dashboard')
                <x-back-link :fallback="route('dashboard')" label="Back to Dashboard" />
            @endmoduleRoute

            <p class="account-help">
                Create an account here. Super admin manages passwords,
                account status and module permissions in System User.
                New Admin accounts inherit your current module permissions.
            </p>

            @include('admin.accounts.partials.create-form')

        </main>

    </div>

</body>
</html>
