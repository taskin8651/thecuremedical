<dialog class="form-card border shadow p-4 rounded-4" id="storefront-app" aria-labelledby="storefront-app-title"
  data-worker="{{ asset('cure-sw.js') }}" data-app-name="{{ $biz }}" style="width:min(32rem,calc(100% - 2rem));max-height:calc(100% - 2rem);overflow:auto">
  <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
    <h2 class="h4 mb-0" id="storefront-app-title">App settings</h2>
    <form method="dialog"><button class="btn-close" type="submit" aria-label="Close app settings"></button></form>
  </div>
  <div class="pb-3">
    <h3 class="h6">Add to your home screen</h3>
    <button class="btn-cure btn-sm-c" type="button" data-install-app>Install app</button>
    <p class="small text-muted-c mt-2 mb-0" role="status" data-install-status></p>
  </div>
  <div class="border-top py-3">
    <h3 class="h6">Delivery location</h3>
    <p class="small text-muted-c mb-2" data-location-status>Optional at checkout for home delivery.</p>
    <a href="{{ route('cart.index') }}">Open cart</a>
  </div>
  <div class="border-top pt-3">
    <h3 class="h6">Notifications</h3>
    <button class="btn-cure-outline btn-sm-c" type="button" data-notification-app>Allow notifications</button>
    <p class="small text-muted-c mt-2 mb-0" role="status" data-notification-status></p>
  </div>
</dialog>
