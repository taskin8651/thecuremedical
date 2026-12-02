@extends('site.layout')
@section('title', 'Create customer account')
@section('content')
@include('site.partials.hero', ['crumbs' => ['Create account' => null], 'heading' => 'Create your account'])
<section class="section-sm"><div class="container"><div class="form-card mx-auto" style="max-width:520px">
  @if ($errors->any())<div class="notice danger mb-3" role="alert"><i class="bi bi-exclamation-circle"></i><div>{{ $errors->first() }}</div></div>@endif
  <form method="POST" action="{{ route('customer.register.store') }}">@csrf
    <div class="mb-3"><label class="form-label" for="name">Full name</label><input class="form-control" id="name" name="name" value="{{ old('name') }}" maxlength="150" required autocomplete="name"></div>
    <div class="mb-3"><label class="form-label" for="phone">Mobile number</label><input class="form-control" id="phone" type="tel" name="phone" value="{{ old('phone') }}" maxlength="30" required autocomplete="tel"></div>
    <div class="mb-3"><label class="form-label" for="email">Email address</label><input class="form-control" id="email" type="email" name="email" value="{{ old('email') }}" maxlength="150" required autocomplete="username"></div>
    <div class="mb-3">
      <label class="form-label" for="password">Password</label>
      <x-password-input name="password" minlength="8" required autocomplete="new-password" aria-describedby="password-hint" />
      <div id="password-hint" class="form-text">Use at least 8 characters.</div>
    </div>
    <button class="btn-cure w-100" type="submit">Create account</button>
  </form>
  <hr><p class="mb-0">Already have an account? <a href="{{ route('customer.login') }}">Sign in</a></p>
</div></div></section>
@endsection
