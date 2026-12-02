<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Services\CartService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Throwable;

class CustomerAccountController extends Controller
{
    public function registerForm()
    {
        return Auth::guard('customer')->check()
            ? redirect()->route('customer.orders.index')
            : view('site.customer.register');
    }

    public function register(Request $request, CartService $carts)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'regex:/\A\+?[0-9](?:[ -]?[0-9]){9,14}\z/'],
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', PasswordRule::min(8)],
        ], [
            'phone.regex' => 'Enter a mobile number with 10 to 15 digits.',
        ]);

        $email = Str::lower($data['email']);
        $emailTaken = 'This email is already in use. Sign in or contact the store for help.';
        if (Customer::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => $emailTaken]);
        }

        try {
            $customer = Customer::create([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'email' => $email,
                'password' => Hash::make($data['password']),
                'status' => 'active',
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => $emailTaken]);
        }

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();
        $carts->current($request);

        return redirect()->intended(route('customer.orders.index'))->with('status', 'Your account has been created.');
    }

    public function loginForm()
    {
        return Auth::guard('customer')->check()
            ? redirect()->route('customer.orders.index')
            : view('site.customer.login');
    }

    public function login(Request $request, CartService $carts)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:150'], 'password' => ['required', 'string']]);
        $email = Str::lower($data['email']);
        $key = $email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many sign-in attempts. Please try again shortly.']);
        }
        $credentials = ['email' => [$data['email'], $email], 'password' => $data['password'], 'status' => 'active'];
        if (! Auth::guard('customer')->attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'These credentials do not match an active account.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $carts->current($request);

        return redirect()->intended(route('customer.orders.index'));
    }

    public function logout(Request $request)
    {
        Auth::guard('customer')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('site.home')->with('status', 'You have been signed out.');
    }

    public function profile(Request $request)
    {
        return view('site.customer.profile', ['customer' => $request->user('customer')]);
    }

    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:12'],
        ]);
        $request->user('customer')->update($data);

        return back()->with('status', 'Your account details have been updated.');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:customer'],
            'password' => ['required', 'confirmed', 'different:current_password', PasswordRule::min(8)],
        ]);
        $request->user('customer')->forceFill(['password' => Hash::make($data['password'])])->save();

        return back()->with('status', 'Your password has been changed.');
    }

    public function orders(Request $request)
    {
        return view('site.customer.orders', [
            'orders' => Order::query()->where('customer_id', $request->user('customer')->id)
                ->withCount('items')->latest('id')->paginate(12),
        ]);
    }

    public function order(Request $request, string $order)
    {
        $order = Order::query()->with(['items.product.media', 'shippingZone'])->withExists('payments')
            ->where('customer_id', $request->user('customer')->id)->where('order_number', $order)->firstOrFail();

        return view('site.customer.order', ['order' => $order]);
    }

    public function cancelOrder(Request $request, string $order)
    {
        DB::transaction(function () use ($request, $order) {
            $record = Order::query()->where('customer_id', $request->user('customer')->id)
                ->where('order_number', $order)->lockForUpdate()->firstOrFail();
            abort_unless($record->status === 'pending' && $record->payments()->doesntExist(), 403, 'This order can no longer be cancelled online. Contact the store for help.');
            $record->update(['status' => 'cancelled', 'notes' => trim(($record->notes ? $record->notes."\n" : '').'Cancelled by customer on '.now()->toDateTimeString())]);
        });

        return redirect()->route('customer.orders.show', $order)->with('status', 'Your pending order has been cancelled.');
    }

    public function forgotForm()
    {
        return view('site.customer.forgot-password');
    }

    public function sendResetLink(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:150']]);
        try {
            Password::broker('customers')->sendResetLink($this->passwordResetCredentials($data));
        } catch (Throwable $e) {
            report($e);

            return back()->with('mail_error', 'We could not send email right now. Please try again after mail settings are configured.');
        }

        return back()->with('status', 'If an account uses that email, a password reset link has been sent.');
    }

    public function resetForm(Request $request, string $token)
    {
        return view('site.customer.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::broker('customers')->reset($this->passwordResetCredentials($data), function (Customer $customer, string $password) {
            $customer->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($customer));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
        }

        return redirect()->route('customer.login')->with('status', 'Your password has been reset. Please sign in.');
    }

    private function passwordResetCredentials(array $data): array
    {
        return $data + [
            'status' => 'active',
            'online_account' => fn ($query) => $query->whereNotNull('password'),
        ];
    }
}
