@php
  $storeAddress = trim((string) setting('address'));
  $storePhone = \App\Support\Settings::tel();
  $postalAddress = ['@type' => 'PostalAddress', 'streetAddress' => $storeAddress, 'addressCountry' => 'IN'];
  if (preg_match('/^(.+),\s*([^,]+),\s*([^,]+?)\s+(\d{6})$/s', $storeAddress, $addressParts)) {
      $postalAddress['streetAddress'] = trim($addressParts[1]);
      $postalAddress['addressLocality'] = trim($addressParts[2]);
      $postalAddress['addressRegion'] = trim($addressParts[3]);
      $postalAddress['postalCode'] = $addressParts[4];
  }
  $businessUrl = route('site.home');
  $pharmacy = [
      '@context' => 'https://schema.org',
      '@type' => 'Pharmacy',
      '@id' => $businessUrl.'#pharmacy',
      'name' => setting('business_name'),
      'url' => $businessUrl,
      'telephone' => $storePhone,
      'address' => $postalAddress,
  ];
@endphp
@if ($storeAddress !== '' && $storePhone !== '+')
  <script type="application/ld+json">{!! json_encode($pharmacy, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@endif
