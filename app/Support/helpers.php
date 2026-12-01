<?php

use App\Support\Settings;

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }
}

if (! function_exists('setting_url')) {
    function setting_url(string $key): ?string
    {
        return Settings::url($key);
    }
}

if (! function_exists('feature')) {
    /** feature('ordering') => ordering_enabled setting */
    function feature(string $name): bool
    {
        return Settings::bool($name.'_enabled');
    }
}

if (! function_exists('money')) {
    function money(float|int|string|null $value): string
    {
        return $value === null || $value === '' ? '-' : '₹'.number_format((float) $value, 2);
    }
}

if (! function_exists('markdown_safe')) {
    /** Render admin-written Markdown with raw HTML stripped (XSS-safe). */
    function markdown_safe(?string $text): \Illuminate\Support\HtmlString
    {
        return new \Illuminate\Support\HtmlString(
            \Illuminate\Support\Str::markdown((string) $text, ['html_input' => 'strip', 'allow_unsafe_links' => false])
        );
    }
}

if (! function_exists('public_cart_unavailable_reason')) {
    /** Explain why a catalogue item cannot be added to an online order. */
    function public_cart_unavailable_reason(\App\Models\Product $product): ?string
    {
        if (! $product->is_active || $product->trashed()) {
            return 'This product is currently unavailable.';
        }
        if ($product->requires_prescription) {
            return 'Prescription products must be handled by the pharmacist in store.';
        }
        if (! $product->is_verified) {
            return 'The store must verify this product before it can be ordered online.';
        }
        if (! feature('ordering')) {
            return 'Online ordering has not been enabled by the store yet.';
        }

        return null;
    }
}
