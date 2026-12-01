(() => {
    const address = document.getElementById('delivery-address');
    const delivery = document.getElementById('delivery');
    const pickup = document.getElementById('pickup');
    const location = document.getElementById('delivery-location');
    const locate = document.getElementById('use-current-location');
    const status = document.getElementById('delivery-location-status');
    const coordinates = document.getElementById('delivery-coordinates');
    const latitude = document.getElementById('shipping_latitude');
    const longitude = document.getElementById('shipping_longitude');
    const remove = document.getElementById('remove-delivery-location');
    const fields = {
        address: document.getElementById('shipping_address'),
        city: document.getElementById('shipping_city'),
        pincode: document.getElementById('shipping_pincode'),
    };
    let locationAttempt = 0;

    function syncFulfillment() {
        address.hidden = !delivery.checked;
        address.disabled = !delivery.checked;
        for (const field of address.querySelectorAll('[data-delivery-required]')) {
            field.required = delivery.checked;
        }
        if (!delivery.checked) {
            locationAttempt++;
            locate.disabled = false;
            status.textContent = 'Optional. Share a pin to help the store find your delivery address.';
        }
    }

    function updateCoordinates() {
        coordinates.hidden = latitude.value === '' && longitude.value === '';
    }

    async function lookupAddress() {
        const url = locate.dataset.addressLookup;
        if (!url) return { message: 'Address autofill is not enabled on this checkout.' };

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': locate.form.elements.namedItem('_token').value,
                },
                body: JSON.stringify({ shipping_latitude: latitude.value, shipping_longitude: longitude.value }),
            });
            if (response.redirected || [401, 419].includes(response.status)) {
                return { message: 'Your checkout session expired. Reload checkout to use address autofill.' };
            }
            if (response.status === 204) {
                return { message: 'No address was found near this pin.' };
            }
            if (response.status === 429) {
                return { message: 'Too many address lookups. Try again in a minute.' };
            }
            if (!response.headers.get('content-type')?.includes('application/json')) {
                return { message: 'This checkout could not reach the address lookup endpoint.' };
            }

            const result = await response.json();
            if (response.ok) return { address: result };
            return { message: [502, 503].includes(response.status) ? result.message : 'Address lookup could not complete.' };
        } catch {
            return { message: 'The address lookup request could not connect.' };
        }
    }

    locate.addEventListener('click', () => {
        if (!window.isSecureContext || !navigator.geolocation) {
            status.textContent = 'Current location is unavailable in this browser. Enter your delivery address manually.';
            return;
        }

        const attempt = ++locationAttempt;
        const previousValues = Object.fromEntries(Object.entries(fields).map(([key, field]) => [key, field.value]));
        locate.disabled = true;
        status.textContent = 'Getting your current location…';
        navigator.geolocation.getCurrentPosition(async ({ coords }) => {
            if (attempt !== locationAttempt) return;
            latitude.value = coords.latitude.toFixed(7);
            longitude.value = coords.longitude.toFixed(7);
            updateCoordinates();
            if (locate.dataset.addressLookup) status.textContent = 'Looking up your delivery address…';
            const { address: suggestion, message } = await lookupAddress();
            if (attempt !== locationAttempt) return;

            const filled = Object.entries(fields).filter(([key, field]) => {
                const value = suggestion?.[key];
                return typeof value === 'string' && value.trim() !== '' && field.value === previousValues[key];
            });
            for (const [key, field] of filled) field.value = suggestion[key];
            locate.disabled = false;
            status.textContent = filled.length
                ? (suggestion.address
                    ? 'Address details filled from your location. Check the address and add any missing details.'
                    : 'Nearby delivery details filled. Enter and verify your house number and street.')
                : (message ? 'Location added. '+message+' You can enter the delivery address manually.'
                    : 'Location added. Review your existing delivery address.');
        }, () => {
            if (attempt !== locationAttempt) return;
            locate.disabled = false;
            status.textContent = coordinates.hidden
                ? 'Could not get your location. You can continue with the delivery address you enter.'
                : 'Could not update your location. You can keep or remove the existing pin.';
        }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 });
    });

    remove.addEventListener('click', () => {
        locationAttempt++;
        locate.disabled = false;
        latitude.value = '';
        longitude.value = '';
        updateCoordinates();
        status.textContent = 'Location removed. You can continue with your delivery address.';
        locate.focus();
    });

    delivery.addEventListener('change', syncFulfillment);
    pickup.addEventListener('change', syncFulfillment);
    location.hidden = false;
    remove.hidden = false;
    updateCoordinates();
    syncFulfillment();
})();
