(() => {
    const copy = document.getElementById('copy-delivery-address');
    if (copy && navigator.clipboard?.writeText) {
        const status = document.getElementById('copy-delivery-status');
        copy.hidden = false;
        copy.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(copy.dataset.address);
                status.textContent = 'Delivery address copied.';
            } catch {
                status.textContent = 'Select the delivery address above to copy it manually.';
            }
        });
    }

    const container = document.getElementById('delivery-map');
    if (!container) return;

    const status = document.getElementById('delivery-map-status');
    if (!window.L) {
        status.hidden = false;
        return;
    }

    const pin = [Number(container.dataset.latitude), Number(container.dataset.longitude)];
    container.hidden = false;
    const map = window.L.map(container, { scrollWheelZoom: false }).setView(pin, 17);
    const tiles = window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        referrerPolicy: 'strict-origin-when-cross-origin',
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
    });
    let hasTiles = false;
    tiles.on('tileload', () => {
        hasTiles = true;
        status.hidden = true;
    });
    tiles.on('tileerror', () => {
        if (!hasTiles) status.hidden = false;
    });
    tiles.addTo(map);
    window.L.marker(pin, { title: 'Saved delivery pin', alt: 'Saved delivery pin' }).addTo(map);
})();
