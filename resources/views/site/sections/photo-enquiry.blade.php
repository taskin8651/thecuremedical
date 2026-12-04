@php
  $customer = auth()->guard('customer')->user();
  $customer = $customer?->status === 'active' ? $customer : null;
  $photoErrors = $errors->getBag('photoEnquiry');
  $uploadsEnabled = feature('prescriptions');
  $reference = session('photo_enquiry_reference');
@endphp
@push('head')
  <link rel="stylesheet" href="{{ asset('assets/css/photo-enquiry.css') }}?v={{ filemtime(public_path('assets/css/photo-enquiry.css')) }}">
@endpush
<section class="photo-enquiry" id="photo-enquiry" aria-labelledby="photo-enquiry-title">
  <div class="container">
    <div class="photo-enquiry-card">
      <span class="photo-enquiry-icon" aria-hidden="true"><i class="bi bi-file-earmark-medical"></i></span>
      <div class="photo-enquiry-copy">
        <h2 id="photo-enquiry-title">{{ $uploadsEnabled ? 'Send a photo to the pharmacy' : 'Prescription and medicine enquiries' }}</h2>
        @if ($uploadsEnabled)<p>Prescription, tablet or skin photo.</p>@endif
      </div>
      @if ($uploadsEnabled)
        <button type="button" class="btn-cure-light photo-enquiry-action" id="photo-enquiry-open" aria-haspopup="dialog" aria-controls="photo-enquiry-dialog" hidden>Upload photo</button>
        <noscript><a href="{{ route('site.contact') }}" class="btn-cure-light photo-enquiry-action">Contact pharmacy</a></noscript>
      @else
        <a href="{{ route('site.contact') }}" class="btn-cure-light photo-enquiry-action">Contact pharmacy</a>
      @endif
    </div>

    @if ($uploadsEnabled)
      <dialog class="photo-dialog" id="photo-enquiry-dialog" aria-labelledby="photo-dialog-title" @if ($reference || $photoErrors->any()) data-auto-open @endif>
        <div class="photo-dialog-panel">
          <button type="button" class="btn-icon photo-dialog-close" id="photo-enquiry-close" aria-label="Close upload"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
          <h2 class="photo-upload-form-title" id="photo-dialog-title" tabindex="-1" autofocus>{{ $reference ? 'Photo sent' : 'Send a photo' }}</h2>
          @if ($reference)
            <div class="photo-upload-success" id="photo-upload-success">
              <p>Copy your reference number or take a screenshot before closing. Share it with the pharmacy when you call about your upload.</p>
              <div class="photo-reference-actions">
                <strong id="photo-reference-number">{{ $reference }}</strong>
                <button type="button" class="btn-cure-outline" id="photo-copy-reference"><i class="bi bi-copy" aria-hidden="true"></i> Copy reference</button>
              </div>
              <p class="photo-reference-status" id="photo-reference-status" role="status"></p>
            </div>
          @endif
          <form method="POST" action="{{ route('site.photo-enquiry') }}" enctype="multipart/form-data" id="photo-enquiry-form" @if ($reference) hidden @endif>
            @csrf
            <div class="hp" aria-hidden="true"><label>Leave this empty<input name="company_website" type="text" tabindex="-1" autocomplete="off"></label></div>
            <fieldset>
              <legend class="visually-hidden">Photo type</legend>
              <div class="photo-type-options">
                @foreach (['prescription' => 'Prescription', 'tablet' => 'Tablet', 'skin' => 'Skin photo'] as $type => $label)
                  <label>
                    <input class="visually-hidden" type="radio" name="upload_type" value="{{ $type }}" @checked(old('upload_type', 'prescription') === $type) required>
                    <span>{{ $label }}</span>
                  </label>
                @endforeach
              </div>
              @error('upload_type', 'photoEnquiry')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </fieldset>
            <div class="photo-file-actions">
              <label class="photo-file-picker">
                <input id="photo-file" name="attachment" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="visually-hidden" aria-labelledby="photo-file-label" aria-describedby="photo-file-help" required>
                <span class="photo-file-content">
                  <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                  <span>
                    <strong id="photo-file-label">Choose photo or PDF</strong>
                    <span class="photo-file-help" id="photo-file-help">Up to 8 MB</span>
                  </span>
                </span>
              </label>
              <button type="button" id="photo-camera-open" class="photo-camera-button"><i class="bi bi-camera" aria-hidden="true"></i> Take photo</button>
              <input id="photo-camera" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" hidden>
            </div>
            <div class="photo-camera-preview" id="photo-camera-preview" hidden>
              <video id="photo-camera-video" aria-label="Live camera preview" autoplay muted playsinline></video>
              <div class="photo-camera-controls">
                <button type="button" id="photo-camera-capture" class="btn-cure btn-sm-c" disabled>Capture photo</button>
                <button type="button" id="photo-camera-cancel" class="photo-camera-button">Cancel</button>
              </div>
            </div>
            <p class="photo-camera-status" id="photo-camera-status" role="status"></p>
            <button type="button" id="photo-camera-native" class="photo-camera-button" hidden>Use device camera picker</button>
            <span class="photo-file-name" id="photo-file-name" aria-live="polite"></span>
            @error('attachment', 'photoEnquiry')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            <div class="photo-phone-field">
              <label for="photo-phone" class="form-label">Phone number</label>
              <input id="photo-phone" name="phone" type="tel" class="form-control" autocomplete="tel" maxlength="21" value="{{ old('phone', $customer?->phone) }}" required @error('phone', 'photoEnquiry') aria-invalid="true" aria-describedby="photo-phone-error" @enderror>
              @error('phone', 'photoEnquiry')<div class="invalid-feedback d-block" id="photo-phone-error">{{ $message }}</div>@enderror
            </div>
            <input id="photo-latitude" name="latitude" type="hidden">
            <input id="photo-longitude" name="longitude" type="hidden">
            <div class="photo-location-row">
              <button type="button" id="photo-locate" class="photo-location-button"><i class="bi bi-geo-alt" aria-hidden="true"></i> Add location <span>(optional)</span></button>
              <button type="button" id="photo-remove-location" class="photo-location-button" hidden>Remove location</button>
              <span id="photo-location-status" role="status"></span>
            </div>
            @if ($photoErrors->has('latitude') || $photoErrors->has('longitude'))<div class="invalid-feedback d-block">Share your location again or continue without it.</div>@endif
            <button type="submit" class="btn-cure w-100 photo-submit">Send to pharmacy</button>
          </form>
        </div>
      </dialog>
      @push('scripts')
        <script defer src="{{ asset('assets/js/photo-enquiry.js') }}?v={{ filemtime(public_path('assets/js/photo-enquiry.js')) }}"></script>
      @endpush
    @endif
  </div>
</section>
