<!DOCTYPE html>
<html lang="en" dir="ltr" data-nav-layout="vertical" data-vertical-style="overlay" data-theme-mode="light" data-header-styles="light" data-menu-styles="light" data-toggled="close">
<head>
    <!-- Meta Data -->
    <meta charset="UTF-8">
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
   

    <!-- Title -->
    <title>YuktiOne Admin</title>
    @include('partials.dm-sans')

    <!-- Favicon -->
    <link rel="icon" href="{{ asset('frontend/assets/Yuktione_logo.png') }}" type="image/png">

    <!-- Bootstrap Css -->
    <link id="style" href="{{ asset('admin/assets/libs/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">

    <!-- Style Css -->
    <link href="{{ asset('admin/assets/css/styles.css') }}" rel="stylesheet">

    <!-- Icons Css -->
    <link href="{{ asset('admin/assets/css/icons.css') }}" rel="stylesheet">
</head>    
    
<body class="authentication-background">
    <div class="container-lg">
        <div class="row justify-content-center align-items-center authentication authentication-basic h-100">
            <div class="col-xxl-4 col-xl-5 col-lg-5 col-md-6 col-sm-8 col-12">

                <div class="card custom-card my-4 auth-circle">
                    
                    <div class="card-body p-5">
                            <div class="d-flex justify-content-center"> 
				<a href="{{ route('home') }}"><img src="{{ asset('frontend/assets/Yuktione_logo.png') }}" width="auto" height="72" alt="YuktiOne" class="logo_sticky"></a>
                </div>
                        <p class="h4 mb-2 fw-semibold">Sign In</p>

                        @if (session('status'))
                            <div class="alert alert-success py-2" role="status">{{ session('status') }}</div>
                        @endif
                        @if ($errors->any())
                            <div class="alert alert-danger py-2" role="alert">{{ $errors->first() }}</div>
                        @endif

                        <!-- Login Form Start -->
                        <form action="{{ route('admin.store') }}" method="POST">
                            @csrf
                            <div class="row gy-3">
                                <div class="col-xl-12">
                                    <label for="signin-email" class="form-label text-default">Email</label>
                                    <input type="email" class="form-control" name="email" id="signin-email" value="{{ old('email') }}" placeholder="Email" required>
                                </div>

                                <div class="col-xl-12 mb-2">
                                    <label for="signin-password" class="form-label text-default d-block">
                                        Password 
                                        <a href="{{ url('reset-password-basic') }}" class="float-end link-danger op-5 fw-medium fs-12">Forget password?</a>
                                    </label>
                                    <div class="position-relative">
                                        <input type="password" class="form-control" name="password" id="signin-password" placeholder="Password" required>
                                        <a href="javascript:void(0);" class="show-password-button text-muted" onclick="createpassword('signin-password',this)">
                                            <i class="ri-eye-off-line align-middle"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>

                            <div class="d-grid mt-4">
                                <button type="submit" class="btn btn-primary">Sign In</button>
                            </div>
                        </form>
                        <!-- Login Form End -->

                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="{{ asset('admin/assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('admin/assets/js/authentication-main.js') }}"></script>
    <script src="{{ asset('admin/assets/js/show-password.js') }}"></script>
</body>
</html>
