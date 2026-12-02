<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Notifications\CustomerResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_customer_can_register_and_access_orders_and_checkout_without_email_verification(): void
    {
        Notification::fake();

        $this->get(route('checkout.create'))->assertRedirect(route('customer.login'));
        $this->get(route('customer.register'))->assertOk()
            ->assertSee('Mobile number')->assertSee('data-password-toggle', false)
            ->assertDontSee('name="password_confirmation"', false);
        $this->from(route('customer.register'))->post(route('customer.register.store'), [
            'name' => 'Test Customer', 'email' => 'Customer@example.test', 'password' => 'pass123',
        ])->assertSessionHasErrors(['phone', 'password']);

        $this->post(route('customer.register.store'), [
            'name' => 'Test Customer',
            'email' => 'Customer@example.test',
            'phone' => '+91 98765 43210',
            'password' => 'pass1234',
        ])->assertRedirect(route('checkout.create'));

        $customer = Customer::where('email', 'customer@example.test')->firstOrFail();
        $this->assertSame('+91 98765 43210', $customer->phone);
        $this->assertAuthenticatedAs($customer, 'customer');
        $this->assertNull($customer->email_verified_at);
        $this->get(route('customer.orders.index'))->assertOk();
        $this->get(route('checkout.create'))->assertRedirect(route('cart.index'));
        Notification::assertNothingSent();
        $this->post(route('customer.logout'));

        $this->get(route('customer.login'))->assertOk()
            ->assertSee('Forgot password?')->assertSee('data-password-toggle', false);
        $this->post(route('customer.login.store'), [
            'email' => 'Customer@example.test',
            'password' => 'pass1234',
        ])->assertRedirect(route('customer.orders.index'));
        $this->assertAuthenticatedAs($customer, 'customer');
        $this->get(route('customer.orders.index'))->assertOk();
    }

    public function test_existing_store_records_cannot_be_claimed_through_registration_or_password_reset(): void
    {
        Notification::fake();
        $customer = Customer::create(['name' => 'Store Customer', 'email' => 'Store@example.test']);

        $this->from(route('customer.register'))->post(route('customer.register.store'), [
            'name' => 'New Customer', 'email' => 'store@example.test',
            'phone' => '9876543210', 'password' => 'pass1234',
        ])->assertSessionHasErrors('email');
        $this->assertGuest('customer');
        $this->assertEquals(1, Customer::count());

        $this->post(route('customer.password.email'), ['email' => $customer->email]);
        Notification::assertNothingSent();
        $this->post(route('customer.password.update'), [
            'email' => $customer->email,
            'token' => Password::broker('customers')->createToken($customer),
            'password' => 'a long passphrase',
            'password_confirmation' => 'a long passphrase',
        ])->assertSessionHasErrors('email');
        $this->assertNull($customer->fresh()->password);
    }

    public function test_a_customer_can_reset_their_password_without_a_verified_email(): void
    {
        Notification::fake();
        $customer = Customer::create([
            'name' => 'Test Customer', 'email' => 'customer@example.test', 'password' => 'a long passphrase',
        ]);
        $this->post(route('customer.password.email'), ['email' => $customer->email]);
        Notification::assertSentTo($customer, CustomerResetPassword::class);
        $reset = Notification::sent($customer, CustomerResetPassword::class)->sole();
        $this->post(route('customer.password.update'), [
            'email' => $customer->email,
            'token' => $reset->token,
            'password' => 'newpass8',
            'password_confirmation' => 'newpass8',
        ])->assertRedirect(route('customer.login'));
    }
}
