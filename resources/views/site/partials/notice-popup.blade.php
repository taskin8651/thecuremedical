@if (\App\Support\Settings::bool('notice_enabled'))
  @php
    $installNotice = \App\Support\Settings::bool('notice_install_app');
    $title = setting('notice_title');
    $description = setting('notice_description');
    $image = setting_url('notice_image');
    $link = setting('notice_link');
    $linkLabel = setting('notice_link_label') ?: 'Learn more';
    $revision = hash('sha256', serialize([$installNotice, $title, $description, $image, $link, $linkLabel]));
  @endphp
  @if ($installNotice || $title || $description || $image || $link)
    <dialog class="storefront-notice" id="storefront-notice" aria-labelledby="storefront-notice-title"
      data-install-notice="{{ $installNotice ? '1' : '0' }}" data-notice-revision="{{ $revision }}">
      <div class="storefront-notice-panel">
        <form method="dialog" class="storefront-notice-close">
          <button class="btn-icon" type="submit" aria-label="Close notice"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </form>
        @if ($image)
          <img class="storefront-notice-image" src="{{ $image }}" alt="" loading="lazy">
        @elseif ($installNotice)
          <img class="storefront-notice-icon" src="{{ asset('assets/icons/app-192.png') }}" alt="" width="64" height="64">
        @endif
        <h2 id="storefront-notice-title" tabindex="-1" autofocus>{{ $title ?: ($installNotice ? 'Install our app' : 'Notice') }}</h2>
        @if ($description || $installNotice)
          <p class="storefront-notice-description">{{ $description ?: 'Add The Cure to your home screen for quick access to the pharmacy.' }}</p>
        @endif
        @if ($installNotice || $link)
          <div class="storefront-notice-actions">
            @if ($installNotice)<button type="button" class="btn-cure" data-notice-install><i class="bi bi-phone" aria-hidden="true"></i> Install app</button>@endif
            @if ($link)<a class="{{ $installNotice ? 'btn-cure-outline' : 'btn-cure' }}" href="{{ $link }}">{{ $linkLabel }}</a>@endif
          </div>
        @endif
        @if ($installNotice)<p class="storefront-notice-status" data-notice-install-status role="status"></p>@endif
      </div>
    </dialog>
  @endif
@endif
