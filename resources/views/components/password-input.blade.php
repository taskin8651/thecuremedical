@props(['id' => 'password'])

<div class="position-relative">
  <input id="{{ $id }}" type="password" {{ $attributes->class(['form-control', 'pe-5']) }}>
  <button type="button" class="btn btn-link text-secondary position-absolute top-50 end-0 translate-middle-y me-1" data-password-toggle aria-controls="{{ $id }}" aria-label="Show password" hidden>
    <i class="bi bi-eye" aria-hidden="true"></i>
  </button>
</div>
