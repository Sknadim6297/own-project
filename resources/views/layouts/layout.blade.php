<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	@php
		$brandName = config('yuktione.name', 'YuktiOne');
		$showReferralSharing = app(\App\Services\ReferAndEarn\ReferralSharing::class)->availableOnPage(request());
		$isAuthenticationRoute = request()->routeIs('login', 'professional.login', 'terms.accept.show');
		$isCustomerPanelFlow = request()->routeIs(
			'user.booking',
			'user.booking.summary',
			'user.booking.success',
			'user.booking.retry',
			'user.customer.booking.retry',
			'user.event.booking.success',
			'event.booking.success',
			'user.my-bookings'
		);
		$defaultPublicTitle = $brandName . ' | Find Verified Experts for Career, Health & Finance';
		$defaultPublicDescription = 'Discover trusted professionals in career counselling, business, health, finance, and more. Book verified experts easily with ' . $brandName . '.';
	@endphp
	<meta name="author" content="{{ $brandName }}">
	<meta name="csrf-token" content="{{ csrf_token() }}">
	@include('partials.dm-sans')
	
	<!-- SEO Meta Tags -->
	<meta name="robots" content="index, follow">
	<meta name="googlebot" content="index, follow">
	<link rel="canonical" href="{{ url()->current() }}">
	
	@hasSection('meta')
		@yield('meta')
	@else
		<!-- Default Meta Tags -->
		<meta name="description" content="@yield('meta_description', isset($metaDescription) ? $metaDescription : $defaultPublicDescription)">
		<meta name="keywords" content="career counselling, health experts, finance professionals, business consultants, verified experts, professional consultation, appointment booking, {{ $brandName }}">
		
		<!-- Open Graph Meta Tags for Social Media -->
		<meta property="og:title" content="{{ isset($metaTitle) ? $metaTitle : $defaultPublicTitle }}">
		<meta property="og:description" content="{{ isset($metaDescription) ? $metaDescription : $defaultPublicDescription }}">
		<meta property="og:type" content="website">
		<meta property="og:url" content="{{ url()->current() }}">
		<meta property="og:site_name" content="{{ $brandName }}">
		<meta property="og:image" content="{{ asset('frontend/assets/Yuktione_logo.png') }}">
		
		<!-- Twitter Card Meta Tags -->
		<meta name="twitter:card" content="summary_large_image">
		<meta name="twitter:title" content="{{ isset($metaTitle) ? $metaTitle : $defaultPublicTitle }}">
		<meta name="twitter:description" content="{{ isset($metaDescription) ? $metaDescription : $defaultPublicDescription }}">
		<meta name="twitter:image" content="{{ asset('frontend/assets/Yuktione_logo.png') }}">
		
		<title>@yield('title', isset($metaTitle) ? $metaTitle : $defaultPublicTitle)</title>
	@endif
	@stack('head')

	@if ($isAuthenticationRoute)
		<link href="{{ asset('frontend/assets/css/yuktione-brand.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-brand.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-icons.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-icons.css')) }}" rel="stylesheet">
		@vite([
			'resources/css/tazen.css',
			'resources/css/auth-theme.css',
			'resources/css/yuktione-feedback.css',
		])
	@else
	<!-- Font Awesome (cdnjs — same reliable source used by customer/professional panels) -->
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" integrity="sha512-iecdLmaskl7CVkqkXNQ/ZH/XLlvWZOJyj7Yy7tcenmpD1ypASozpmT/E0iPtmFIB46ZmdtAc9eNBvH0H/ZpiBw==" crossorigin="anonymous" referrerpolicy="no-referrer">

	<!-- slick / owl kept for pages that still initialise those carousels -->
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/slick-carousel/1.8.1/slick.min.css" />
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/slick-carousel/1.8.1/slick-theme.min.css" />
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/assets/owl.carousel.min.css" />
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/assets/owl.theme.default.min.css" />
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" />

	<!-- Project CSS -->
	<link href="{{ asset('frontend/assets/css/bootstrap.min.css') }}" rel="stylesheet">
	<link href="{{ asset('frontend/assets/css/style.css') }}" rel="stylesheet">
	<link href="{{ asset('frontend/assets/css/form.css') }}" rel="stylesheet">
	<link href="{{ asset('frontend/assets/css/home.css') }}" rel="stylesheet">
	<link href="{{ asset('frontend/assets/css/custom.css') }}" rel="stylesheet">
	<link href="{{ asset('frontend/assets/css/new-style.css') }}" rel="stylesheet">
	<link href="{{ asset('frontend/assets/css/layout.css') }}" rel="stylesheet">
	<link rel="stylesheet" href="{{ asset('frontend/assets/css/responsive2.css') }}" media="screen and (max-width: 992px)">

	@yield('styles')
	@stack('styles')
	@if ($showReferralSharing)
		@include('frontend.refer-and-earn.partials.sharing-styles')
		@vite('resources/js/refer-and-earn.js')
	@endif

	<!-- Bootstrap Bundle -->
	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
	<style>
		.item  {
		  display: block;
		
		  height: 400px;
		  
		}
		/* Success toast */
.toast-success {
    background-color: #51A351 !important;
    color: #fff !important;
}

/* Error toast */
.toast-error {
    background-color: #BD362F !important;
    color: #fff !important;
}

/* Info toast */
.toast-info {
    background-color: #2F96B4 !important;
    color: #fff !important;
}

/* Warning toast */
.toast-warning {
    background-color: #F89406 !important;
    color: #fff !important;
}

</style>
	
	<style>
		.question {
			display: none;
		}
		.question.active {
			display: block;
		}
		.form-check {
			margin-bottom: 10px;
		}
		.card-body {
			height: 200px;
			background-size: cover;
			background-position: center;
		}
		.one { background-color: #f8d7da; }
		.two { background-color: #d1e7dd; }
		.three { background-color: #cfe2ff; }
		.four { background-color: #fff3cd; }
		.five { background-color: #e2e3e5; }
		.six { background-color: #d9f2f9; }
		.seven { background-color: #f8d7da; }
		.eight { background-color: #d1e7dd; }
		.btn_1 {
			background: #4e63d7;
			color: #fff;
			padding: 8px 20px;
			border-radius: 30px;
			border: none;
			text-decoration: none;
			display: inline-block;
		}
		.btn_1:hover {
			background: #3a4eb3;
			color: #fff;
		}
		.content-discover {
			display: flex;
			justify-content: space-between;
			align-items: center;
		}
	</style>

	<!-- YuktiOne Favicon -->
	<link rel="icon" type="image/png" href="{{ asset('frontend/assets/Yuktione_logo.png') }}">
	<link rel="icon" type="image/png" sizes="16x16" href="{{ asset('frontend/assets/Yuktione_logo.png') }}">
	<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('frontend/assets/Yuktione_logo.png') }}">
	<link rel="icon" type="image/png" sizes="192x192" href="{{ asset('frontend/assets/Yuktione_logo.png') }}">
	<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('frontend/assets/Yuktione_logo.png') }}">
	<link rel="shortcut icon" href="{{ asset('frontend/assets/Yuktione_logo.png') }}">
	<meta name="msapplication-TileImage" content="{{ asset('frontend/assets/Yuktione_logo.png') }}">
	<meta name="theme-color" content="#8a0f4d">
	
	<!-- Schema Markup -->
	@yield('schema')
	@vite('resources/css/yuktione-feedback.css')
	@if ($isCustomerPanelFlow)
		@vite('resources/css/customer-panel.css')
		<link href="{{ asset('frontend/assets/css/yuktione-booking.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-booking.css')) }}" rel="stylesheet">
	@endif
	<link href="{{ asset('frontend/assets/css/yuktione-brand.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-brand.css')) }}" rel="stylesheet">
	<link href="{{ asset('frontend/assets/css/yuktione-icons.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-icons.css')) }}" rel="stylesheet">
	<link href="{{ asset('frontend/assets/css/yuktione-programmes-empty.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-programmes-empty.css')) }}" rel="stylesheet">
	<link href="{{ asset('frontend/assets/css/yuktione-auth-gate.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-auth-gate.css')) }}" rel="stylesheet">
	<link href="{{ asset('frontend/assets/css/tazen-public-chrome.css') }}?v={{ filemtime(public_path('frontend/assets/css/tazen-public-chrome.css')) }}" rel="stylesheet">
	<link href="{{ asset('frontend/assets/css/yuktione-footer.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-footer.css')) }}" rel="stylesheet">
	@if (request()->routeIs('home'))
		<link href="{{ asset('frontend/assets/css/yuktione-home.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-home.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-hero.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-hero.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-categories.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-categories.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-tools.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-tools.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-services.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-services.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-featured-experts.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-featured-experts.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-insights.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-insights.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-talk.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-talk.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-why-choose.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-why-choose.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-programmes-showcase.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-programmes-showcase.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-join-professional.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-join-professional.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-join-testimonials.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-join-testimonials.css')) }}" rel="stylesheet">
		@if (config('yuktione.programmes_enabled'))
			<link href="{{ asset('frontend/assets/css/yuktione-programmes.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-programmes.css')) }}" rel="stylesheet">
		@endif
		<link href="{{ asset('admin/assets/css/icons.css') }}" rel="stylesheet">
	@endif
	@if (config('yuktione.programmes_enabled') && request()->routeIs('event.list', 'event.details'))
		<link href="{{ asset('frontend/assets/css/yuktione-programmes.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-programmes.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('explore', 'gridlisting'))
		<link href="{{ asset('frontend/assets/css/yuktione-explore.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-explore.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('categories.*') || request()->routeIs('tools.index') || request()->routeIs('professionals') || request()->routeIs('event.list', 'programmes.*'))
		<link href="{{ asset('frontend/assets/css/yuktione-brand.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-brand.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-catalog-rows.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-catalog-rows.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-tools.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-tools.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-pro-directory.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-pro-directory.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('categories.*') || request()->routeIs('tools.index') || request()->routeIs('professionals') || request()->routeIs('event.list', 'programmes.*'))
		<link href="{{ asset('frontend/assets/css/yuktione-categories-hub.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-categories-hub.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('categories.*'))
		<link href="{{ asset('frontend/assets/css/yuktione-categories.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-categories.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('professionals'))
		<link href="{{ asset('frontend/assets/css/yuktione-experts.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-experts.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-tools-page.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-tools-page.css')) }}" rel="stylesheet">
		<script src="{{ asset('frontend/assets/js/yuktione-experts.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-experts.js')) }}" defer></script>
	@endif
	@if (request()->routeIs('tools.index') || (request()->routeIs('professionals') && request()->query('view') === 'tools'))
		<link href="{{ asset('frontend/assets/css/yuktione-tools.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-tools.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-tools-page.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-tools-page.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('tools.psychology', 'tools.psychology.*'))
		<link href="{{ asset('frontend/assets/css/yuktione-psychology.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-psychology.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('tools.psychology.mood', 'tools.psychology.mood.emotions', 'tools.psychology.mood.reflection', 'tools.psychology.mood.finish', 'tools.psychology.mood.complete', 'tools.psychology.mood.history'))
		<link href="{{ asset('frontend/assets/css/yuktione-mood.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-mood.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('tools.psychology.journal', 'tools.psychology.journal.finish', 'tools.psychology.journal.history', 'tools.psychology.journal.show', 'tools.psychology.journal.edit'))
		<link href="{{ asset('frontend/assets/css/yuktione-journal.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-journal.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('tools.psychology.gratitude', 'tools.psychology.gratitude.finish', 'tools.psychology.gratitude.complete', 'tools.psychology.gratitude.history', 'tools.psychology.gratitude.show', 'tools.psychology.gratitude.edit'))
		<link href="{{ asset('frontend/assets/css/yuktione-gratitude.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-gratitude.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('tools.career-interest*'))
		<link href="{{ asset('frontend/assets/css/yuktione-career-interest.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-career-interest.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('tools.skills-strengths*'))
		<link href="{{ asset('frontend/assets/css/yuktione-skills-strengths.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-skills-strengths.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('tools.bmi-bmr*'))
		<link href="{{ asset('frontend/assets/css/yuktione-bmi-bmr.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-bmi-bmr.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('tools.pfm*'))
		<link href="{{ asset('frontend/assets/css/yuktione-pfm.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-pfm.css')) }}" rel="stylesheet">
		<script src="{{ asset('frontend/assets/js/yuktione-pfm.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-pfm.js')) }}" defer></script>
	@endif
<<<<<<< Updated upstream
	@if (request()->routeIs('tools.pfm.money-planner*'))
		<link href="{{ asset('frontend/assets/css/yuktione-money-planner.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-money-planner.css')) }}" rel="stylesheet">
		<script src="{{ asset('frontend/assets/js/yuktione-money-planner.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-money-planner.js')) }}" defer></script>
=======
	@if (request()->routeIs('tools.pfm.savings-investment*'))
		<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600&display=swap" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-savings.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-savings.css')) }}" rel="stylesheet">
>>>>>>> Stashed changes
	@endif
	@if (request()->routeIs('tools.ps', 'tools.ps.*'))
		<link href="{{ asset('frontend/assets/css/yuktione-ps.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-ps.css')) }}" rel="stylesheet">
		<script src="{{ asset('frontend/assets/js/yuktione-ps.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-ps.js')) }}" defer></script>
	@endif
	@if (request()->routeIs('tools.water-intake*'))
		<link href="{{ asset('frontend/assets/css/yuktione-water-intake.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-water-intake.css')) }}" rel="stylesheet">
		<script src="{{ asset('frontend/assets/js/yuktione-water-intake.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-water-intake.js')) }}" defer></script>
	@endif
	@if (request()->routeIs('tools.weight-journey*'))
		<link href="{{ asset('frontend/assets/css/yuktione-weight-journey.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-weight-journey.css')) }}" rel="stylesheet">
		<script src="{{ asset('frontend/assets/js/yuktione-weight-journey.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-weight-journey.js')) }}" defer></script>
	@endif
	@if (request()->routeIs('tools.nutrition*'))
		<link href="{{ asset('frontend/assets/css/yuktione-nutrition.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-nutrition.css')) }}" rel="stylesheet">
		<script src="{{ asset('frontend/assets/js/yuktione-nutrition.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-nutrition.js')) }}" defer></script>
	@endif
	@if (request()->routeIs('tools.tarot*'))
		<link href="{{ asset('frontend/assets/css/yuktione-tarot.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-tarot.css')) }}" rel="stylesheet">
		<script src="{{ asset('frontend/assets/js/yuktione-tarot.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-tarot.js')) }}" defer></script>
	@endif
	@if (request()->routeIs('user.yukti-points.*'))
		<link href="{{ asset('frontend/assets/css/yuktione-rewards.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-rewards.css')) }}" rel="stylesheet">
		<script src="{{ asset('frontend/assets/js/yuktione-rewards.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-rewards.js')) }}" defer></script>
	@endif
	<link href="{{ asset('frontend/assets/css/yuktione-navbar.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-navbar.css')) }}" rel="stylesheet">
	@if (request()->routeIs('tools.*'))
		<link href="{{ asset('frontend/assets/css/yuktione-tools-ds.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-tools-ds.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-tool-chrome.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-tool-chrome.css')) }}" rel="stylesheet">
		<link href="{{ asset('frontend/assets/css/yuktione-tool-shell.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-tool-shell.css')) }}" rel="stylesheet">
	@endif

	<link href="{{ asset('frontend/assets/css/yuktione-document.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-document.css')) }}" rel="stylesheet">
	@if (request()->routeIs('home'))
		{{-- Soft-bright overrides last so they win over home/hero/tools/navbar --}}
		<link href="{{ asset('frontend/assets/css/yuktione-home-bright.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-home-bright.css')) }}" rel="stylesheet">
	@endif
	@if (request()->routeIs('tools.pfm.debt-emi'))
		<link href="{{ asset('frontend/assets/css/yuktione-debt-emi-calculator.css') }}?v={{ filemtime(public_path('frontend/assets/css/yuktione-debt-emi-calculator.css')) }}" rel="stylesheet">
	@endif
	@endif
</head>

<body class="@yield('body_class')" data-user-authenticated="{{ auth('user')->check() ? '1' : '0' }}" data-login-url="{{ route('login') }}">

	@if (!$isAuthenticationRoute)
		@include('frontend.sections.header')
	@endif

	@if ($isCustomerPanelFlow)
		<div data-yuktione-panel="customer">
			@yield('content')
		</div>
	@else
		@yield('content')
	@endif

	@if ($showReferralSharing)
		@include('frontend.refer-and-earn.partials.share-with-friend')
	@endif
	
	@if (!$isAuthenticationRoute && (!isset($showFooter) || $showFooter))
		@include('frontend.sections.footer')
	@endif

	<x-yuktione.feedback />

	{{-- Right-edge "Need help?" tab (replaces the old WhatsApp float on all public pages) --}}
	@if (!$isAuthenticationRoute && !request()->routeIs('help.index'))
		<a href="{{ route('help.index') }}" class="yk-help-tab" aria-label="Need help? Open WhatsApp and support form">
			<span class="yk-help-tab__text">Need help?</span>
			<span class="yk-help-tab__chev" aria-hidden="true">&rsaquo;</span>
		</a>
	@endif

	<!-- view-specific scripts will be injected later (after libraries) -->

	@if (!$isAuthenticationRoute)
	<!-- External JS -->
	<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
	<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
	<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

	<!-- Project JS (common_scripts bundles its own jQuery and would wipe earlier plugins) -->
	<script src="{{ asset('frontend/assets/js/common_scripts.min.js') }}"></script>
	{{-- Load carousel plugins after common_scripts so they attach to the final jQuery instance --}}
	<script src="https://cdnjs.cloudflare.com/ajax/libs/slick-carousel/1.8.1/slick.min.js"></script>
	<script src="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/owl.carousel.min.js"></script>
	<script src="{{ asset('frontend/assets/js/isotope.pkgd.min.js') }}"></script>
	<script src="{{ asset('frontend/assets/js/common_func.js') }}"></script>
	<script src="{{ asset('frontend/assets/validate.js') }}"></script>
	<script src="{{ asset('frontend/assets/js/sticky_sidebar.min.js') }}"></script>
	<script src="{{ asset('frontend/assets/js/datepicker_func_1.js') }}"></script>
	<script src="{{ asset('frontend/assets/js/datepicker.min.js') }}"></script>
	<script src="{{ asset('frontend/assets/js/specific_detail.min.js') }}"></script>
	<script src="{{ asset('frontend/assets/js/jquery.cookiebar.js') }}"></script>
	<script>
		$(document).ready(function () {
			if (typeof $.fn.slick === 'function' && $('.slick_slider').length) {
				$('.slick_slider').slick();
			}
		});

		$(window).on("load",function(){
		  var $container = $('.isotope-wrapper');
		  if ($container.length && typeof $.fn.isotope === 'function') {
			$container.isotope({ itemSelector: '.isotope-item', layoutMode: 'masonry' });
		  }
		});
		$('.switch-field').on( 'click', 'input', 'change', function(){
		  var selector = $(this).attr('data-filter');
		  if (typeof $.fn.isotope === 'function') {
			$('.isotope-wrapper').isotope({ filter: selector });
		  }
		});
	</script>


	<script>
		$(document).ready(function () {
			if (typeof $.fn.owlCarousel !== 'function' || !$('.services-carousal').length) {
				return;
			}
			if ($('.services-carousal').hasClass('owl-loaded')) {
				return;
			}
			$('.services-carousal').owlCarousel({
				loop: true,
				margin: 10,
				responsiveClass: true,
				nav: false,
				dots: false,
				autoplay: true,
				autoplayTimeout: 2000,
				autoplayHoverPause: true,
				ltr: true,
				responsive: {
					0: { items: 1 },
					600: { items: 2 },
					1000: { items: 3 }
				}
			});
		});
	</script>


	<script type="text/javascript">
		function openmodal(val) {

			$("#openPopups").modal('show');
			$('#modal_title').val(val);

		}
	</script>
	 <script type="text/javascript">
        $(function(){   
    initSlider();
});


function initSlider() {
    var slider = $(".slider");
    if (!slider.length) {
        return;
    }

    if (!(typeof jQuery !== 'undefined' && typeof jQuery.fn !== 'undefined' && typeof jQuery.fn.slick === 'function')) {
        return;
    }

    slider.on("init", function(slick) {
        checkSlides(this, 0);
    });

    slider.on("beforeChange", function(event, slick, currentSlide, nextSlide) {
        $(this).addClass("changing");
    });

    slider.on("afterChange", function(event, slick, currentSlide) {
        $(this).removeClass("changing");
        checkSlides(this, currentSlide);
    });

    slider.slick({
        prevArrow: "<button type='button' class='slick-prev' aria-label='Previous picture'></button>",
        nextArrow: "<button type='button' class='slick-next' aria-label='Next Picture'></button>",
        centerMode: true,
        variableWidth: true,
        dots: true,
        autoplay: true,
        slidesToShow: 1,
    });
}

function checkSlides(slider, currentSlide) {
    var slides = $(".slide", $(slider));
    slides.removeClass("prev");
    slides.filter(function(index) {
        return $(this).attr("data-slick-index") < currentSlide;
    }).addClass("prev");;
}

    </script>

    <script type="text/javascript">
		(function ($) {
			if (typeof $ === 'undefined' || typeof $.fn === 'undefined' || typeof $.fn.slick !== 'function') {
				return;
			}
			var $slides = $(".property-slide");
			if (!$slides.length) {
				return;
			}
			$slides.slick({
				dots: false,
				infinite: true,
				speed: 300,
				slidesToShow: 2,
				slidesToScroll: 2,
				arrows: true,
				autoplay: true,
				autoplaySpeed: 6000,
				prevArrow: '<button class="slick-prev fa-solid fa-arrow-left" aria-label="Prev"></button>',
				nextArrow: '<button class="slick-next fa-solid fa-arrow-right" aria-label="Next"></button>',
				responsive: [
					{ breakpoint: 992, settings: { slidesToShow: 2, slidesToScroll: 2 } },
					{ breakpoint: 600, settings: { slidesToShow: 1, slidesToScroll: 1 } },
					{ breakpoint: 480, settings: { slidesToShow: 1, slidesToScroll: 1 } }
				]
			});
		})(jQuery);
    </script>
	<script>
		$(document).ready(function(){
			if (typeof $.fn.slick === 'function' && $('.slick_slider').length && !$('.slick_slider').hasClass('slick-initialized')) {
				$('.slick_slider').slick();
			}
		});
	</script>
	

	<script>
		$(document).ready(function () {
			if (typeof $.fn.owlCarousel !== 'function' || !$('.services-carousal').length) {
				return;
			}
			if ($('.services-carousal').hasClass('owl-loaded')) {
				return;
			}
			$('.services-carousal').owlCarousel({
				loop: true,
				margin: 10,
				responsiveClass: true,
				nav: false,
				dots: false,
				autoplay: true,
				autoplayTimeout: 2000,
				autoplayHoverPause: true,
				ltr: true,
				responsive: {
					0: { items: 1 },
					600: { items: 2 },
					1000: { items: 3 }
				}
			});
		});
	</script>
	<script>
		$(document).ready(function() {
			'use strict';
			$.cookieBar({
				fixed: true,
				zindex: 999,
				autoEnable: false
			});
		});
	</script>
<script>
toastr.options = {
    "positionClass": "toast-top-center",
    "timeOut": "3000",
    "closeButton": true,
    "progressBar": true
};
</script>
<script>
	$(document).ready(function () {
		$('.owl-carousel').owlCarousel({
			loop: true,
			margin: 0,
			autoWidth:true,
		   nav: false,
			responsive: {
				0: {
					items: 1
				},
				600: {
					items: 3
				},
				1000: {
					items: 3
				}
			}
		});
	});
</script>
<script>
$(document).ready(function () {
	$('.gallery-carousal').owlCarousel({
		loop: true,
		margin: 10,
	  
		autoplay: true,           // Enables autoplay
		autoplayHoverPause: true, // Pauses autoplay on hover
		nav: false, 
		responsive: {
			0: {
				items: 1
			},
			600: {
				items: 2
			},
			1000: {
				items: 2
			}
		}
	});
});
</script>


<script>
	const readMoreButton = document.getElementById("read-more");
	if (readMoreButton) {
		readMoreButton.addEventListener("click", function() {
			const fullText = document.getElementById("full-text");
			const shortText = document.getElementById("short-text");

			if (fullText && shortText) {
				if (fullText.style.display === "none") {
					fullText.style.display = "inline";
					shortText.style.display = "none";
					this.textContent = "Read Less";
				} else {
					fullText.style.display = "none";
					shortText.style.display = "inline";
					this.textContent = "Read More";
				}
			}
		});
	}

</script>
	<script src="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.3.4/owl.carousel.min.js"></script>

	<!-- yield view scripts after libraries -->
	@yield('script')

	<!-- Global image fallback: replace broken images with a default placeholder -->
	<script>
		(function(){
			const fallbackSrc = "{{ asset('frontend/assets/img/detail_placeholder.png') }}";
			function onImgError(e) {
				const el = e.target;
				if (!el || el.tagName !== 'IMG') return;
				// Expert/profile cards handle their own initials fallback.
				if (el.dataset.initialsFallback === '1') return;
				// Programme showcase cards use their own public image fallback.
				if (el.dataset.progCardImage === '1') return;
				// Prevent infinite loop
				if (el.dataset.fallbackApplied === '1') return;
				el.dataset.fallbackApplied = '1';
				el.src = fallbackSrc;
			}
			// Capture errors in capture phase to catch as many as possible
			document.addEventListener('error', onImgError, true);
		})();
	</script>
<script>
	let currentQuestion = 1;
	const totalQuestions = 5;
	
	function showQuestion(num) {
		$('.question').hide();
		$('#question' + num).show();
	
		$('#prevBtn').toggle(num > 1);
		$('#nextBtn').toggle(num < totalQuestions);
		$('#submitBtn').toggle(num === totalQuestions);
	}
	
	$('.book-now-btn').on('click', function () {
		const serviceId = $(this).data('service-id');
	
		// Reset navigation
		currentQuestion = 1;
	
		$.ajax({
			url: `/get-mcqs/${serviceId}`,
			method: 'GET',
			success: function (mcq) {
				if (mcq) {
					// Fill the questions
					$('#question1 h6').text('Question 1: ' + mcq.question1);
					$('#q1a').next().text(mcq.option1_a);
					$('#q1b').next().text(mcq.option1_b);
					$('#q1c').next().text(mcq.option1_c);
					$('#q1d').next().text(mcq.option1_d);
	
					$('#question2 h6').text('Question 2: ' + mcq.question2);
					$('#q2a').next().text(mcq.option2_a);
					$('#q2b').next().text(mcq.option2_b);
					$('#q2c').next().text(mcq.option2_c);
					$('#q2d').next().text(mcq.option2_d);
	
					$('#question3 h6').text('Question 3: ' + mcq.question3);
					$('#q3a').next().text(mcq.option3_a);
					$('#q3b').next().text(mcq.option3_b);
					$('#q3c').next().text(mcq.option3_c);
					$('#q3d').next().text(mcq.option3_d);
	
					$('#question4 h6').text('Question 4: ' + mcq.question4);
					$('#q4a').next().text(mcq.option4_a);
					$('#q4b').next().text(mcq.option4_b);
					$('#q4c').next().text(mcq.option4_c);
					$('#q4d').next().text(mcq.option4_d);
	
					$('#question5 h6').text('Question 5: ' + mcq.question5);
					$('#mcqForm textarea[name="q5"]').val('');
	
					showQuestion(currentQuestion);
				}
			}
		});
	});
	
	$('#nextBtn').on('click', function () {
		if (currentQuestion < totalQuestions) {
			currentQuestion++;
			showQuestion(currentQuestion);
		}
	});
	
	$('#prevBtn').on('click', function () {
		if (currentQuestion > 1) {
			currentQuestion--;
			showQuestion(currentQuestion);
		}
	});
	if (typeof serviceId !== 'undefined' && serviceId) {
		$.get('/get-mcq-questions/' + serviceId, function(data) {
		    // fill the modal content with MCQ questions
		    $('#mcqModal .modal-body').html(data);
		    $('#mcqModal').modal('show');
		});
	}
	</script>
	
	
	@if (request()->routeIs('home'))
		<script src="{{ asset('frontend/assets/js/yuktione-home.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-home.js')) }}"></script>
		<script src="{{ asset('frontend/assets/js/yuktione-talk.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-talk.js')) }}"></script>
		<script src="{{ asset('frontend/assets/js/home-category-slider.js') }}?v={{ filemtime(public_path('frontend/assets/js/home-category-slider.js')) }}"></script>
		@if (config('yuktione.programmes_enabled'))
			<script src="{{ asset('frontend/assets/js/yuktione-programmes.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-programmes.js')) }}"></script>
		@endif
	@endif
	@if (config('yuktione.programmes_enabled') && request()->routeIs('event.list'))
		<script src="{{ asset('frontend/assets/js/yuktione-programmes.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-programmes.js')) }}"></script>
	@endif
	@if (config('yuktione.programmes_enabled') && request()->routeIs('event.details'))
		<script src="{{ asset('frontend/assets/js/yuktione-programmes.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-programmes.js')) }}"></script>
	@endif
	@endif
	@stack('scripts')
	@vite('resources/js/yuktione-feedback.js')
	@if ($isAuthenticationRoute)
		@php
			$authFlashes = array_values(array_filter([
				session('status') ? ['success', session('status'), 'Password updated'] : null,
				session('success') ? ['success', session('success'), 'Signed in'] : null,
				session('error') ? ['error', session('error'), 'Something went wrong'] : null,
				session('warning') ? ['warning', session('warning'), 'Please note'] : null,
				session('message') ? ['info', session('message'), 'Please note'] : null,
			]));
		@endphp
		<script type="module">
			const flashes = @json($authFlashes);
			const notify = () => {
				if (!window.YuktioneToast) {
					return false;
				}
				flashes.forEach(([type, message, title]) => {
					if (window.YuktioneToast[type]) {
						window.YuktioneToast[type](message, { title });
					}
				});
				return true;
			};
			if (!notify()) {
				window.addEventListener('load', notify, { once: true });
			}
		</script>
	@endif
	@if (request()->routeIs('tools.pfm.money-planner.results') && session('status'))
		<script type="module">
			const saveStatus = @json(session('status'));
			const saveTitle = saveStatus === 'Calculation already saved.'
				? 'Already saved'
				: 'Calculation saved';
			const notifySave = () => {
				if (!window.YuktioneToast?.success) {
					return false;
				}
				window.YuktioneToast.success(saveStatus, { title: saveTitle });
				return true;
			};
			if (!notifySave()) {
				window.addEventListener('load', notifySave, { once: true });
			}
		</script>
	@endif
	<script src="{{ asset('frontend/assets/js/yuktione-auth-gate.js') }}?v={{ filemtime(public_path('frontend/assets/js/yuktione-auth-gate.js')) }}" defer></script>
</body>
</html>

