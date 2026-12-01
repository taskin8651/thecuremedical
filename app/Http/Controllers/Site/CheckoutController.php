<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\ShippingZone;
use App\Services\CartService;
use App\Services\CustomerOrderService;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    private const LATITUDE_RULES = ['numeric', 'decimal:0,7', 'between:-90,90'];
    private const LONGITUDE_RULES = ['numeric', 'decimal:0,7', 'between:-180,180'];

    public function create(Request $request, CartService $carts)
    {
        $cart = $carts->current($request)->load(['items.product']);
        if ($cart->items->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        $customer = $request->user('customer');
        $zones = ShippingZone::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name']);

        return view('site.checkout', [
            'cart' => $cart,
            'customer' => $customer,
            'zones' => $zones,
            'canOrder' => feature('ordering'),
            'shippingPincode' => old('shipping_pincode', $customer->pincode),
        ]);
    }

    public function lookupAddress(Request $request)
    {
        abort_unless(feature('ordering'), 403);
        $coordinates = $request->validate([
            'shipping_latitude' => ['required', ...self::LATITUDE_RULES],
            'shipping_longitude' => ['required', ...self::LONGITUDE_RULES],
        ]);
        $key = config('services.geoapify.key');
        if (blank($key)) {
            return response()->json(['message' => 'Address autofill is not configured for this store.'], 503);
        }

        $query = [
            'apiKey' => $key,
            'lat' => $coordinates['shipping_latitude'],
            'lon' => $coordinates['shipping_longitude'],
            'format' => 'json',
            'countrycodes' => 'in',
        ];
        try {
            $response = $this->reverseGeocode($query, 8);
        } catch (ConnectionException $exception) {
            $transport = $exception->getPrevious();
            // The original error message may include the API key and customer coordinates.
            $errno = $transport instanceof ConnectException ? ($transport->getHandlerContext()['errno'] ?? null) : null;
            Log::warning('Checkout address lookup connection failed.', [
                'provider' => 'geoapify',
                'curl_errno' => is_int($errno) ? $errno : null,
            ]);

            return response()->json(['message' => 'The store could not reach the address lookup service. Please try again.'], 503);
        }

        if (! $response->successful()) {
            return response()->json(['message' => 'The address lookup service could not complete the request.'], 502);
        }

        $result = $this->indianLocation($response) ?? [];
        $street = trim($result['street'] ?? '');
        $line = $street !== '' ? trim(($result['housenumber'] ?? '').' '.$street) : '';
        if ($line === '' && in_array($result['result_type'] ?? '', ['building', 'street'], true)) {
            $line = trim($result['address_line1'] ?? '');
        }
        $city = collect(['city', 'town', 'village', 'municipality'])
            ->map(fn ($field) => trim($result[$field] ?? ''))->first(fn ($name) => $name !== '') ?? '';
        $pincode = trim($result['postcode'] ?? '');

        try {
            if ($city === '') {
                $locality = $this->indianLocation($this->reverseGeocode($query + ['type' => 'city'], 4));
                $city = trim($locality['city'] ?? $locality['name'] ?? '');
            }
            if ($pincode === '') {
                $postcode = $this->indianLocation($this->reverseGeocode($query + ['type' => 'postcode'], 4));
                $pincode = trim($postcode['postcode'] ?? '');
            }
        } catch (ConnectionException) {
            // The checkout can still use fields found by the first lookup.
        }

        if ($line === '' && $city === '' && $pincode === '') {
            return response()->noContent();
        }

        return response()->json([
            'address' => mb_substr($line, 0, 500),
            'city' => mb_substr($city, 0, 100),
            'pincode' => mb_substr($pincode, 0, 12),
        ])->header('Cache-Control', 'no-store');
    }

    private function reverseGeocode(array $query, int $timeout): Response
    {
        return Http::acceptJson()->connectTimeout(min(5, $timeout))->timeout($timeout)
            ->get('https://api.geoapify.com/v1/geocode/reverse', $query);
    }

    private function indianLocation(Response $response): ?array
    {
        $result = $response->successful() ? $response->json('results.0') : null;

        return is_array($result) && ($result['country_code'] ?? '') === 'in' ? $result : null;
    }

    public function store(Request $request, CartService $carts, CustomerOrderService $orders)
    {
        abort_unless(feature('ordering'), 403, 'Online checkout is currently unavailable.');

        $data = $request->validate([
            'cart_id' => ['required', 'integer'],
            'fulfillment' => ['required', Rule::in(['pickup', 'delivery'])],
            'shipping_name' => ['required', 'string', 'max:150'],
            'shipping_phone' => ['required', 'string', 'max:30'],
            'shipping_address' => ['required_if:fulfillment,delivery', 'nullable', 'string', 'max:500'],
            'shipping_city' => ['required_if:fulfillment,delivery', 'nullable', 'string', 'max:100'],
            'shipping_pincode' => ['required_if:fulfillment,delivery', 'nullable', 'string', 'max:12'],
            'shipping_zone_id' => ['exclude_unless:fulfillment,delivery', 'nullable', 'integer'],
            'shipping_latitude' => ['exclude_unless:fulfillment,delivery', 'required_with:shipping_longitude', 'nullable', ...self::LATITUDE_RULES],
            'shipping_longitude' => ['exclude_unless:fulfillment,delivery', 'required_with:shipping_latitude', 'nullable', ...self::LONGITUDE_RULES],
            'payment_method' => ['required', Rule::in(['store', 'cod'])],
            'notes' => ['nullable', 'string', 'max:500'],
            'terms' => ['accepted'],
        ], [
            'fulfillment.required' => 'Choose home delivery or store pickup before submitting your request.',
            'shipping_address.required_if' => 'Enter your full delivery address.',
            'shipping_city.required_if' => 'Enter the city for home delivery.',
            'shipping_pincode.required_if' => 'Enter the PIN code for home delivery.',
        ]);

        if ($data['fulfillment'] === 'pickup' && $data['payment_method'] !== 'store') {
            throw ValidationException::withMessages(['payment_method' => 'Store pickup must be paid at the store.']);
        }

        $customer = $request->user('customer');
        $cart = $carts->current($request);
        abort_unless((int) $data['cart_id'] === $cart->id, 409, 'Your cart changed. Please review it again.');
        $order = $orders->place($customer, $cart, $data);

        return redirect()->route('customer.orders.show', $order->order_number)
            ->with('status', 'Order request received. The store will contact you to confirm availability and the final price.');
    }
}
