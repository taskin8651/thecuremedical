(() => {
    const dialog = document.getElementById('photo-enquiry-dialog');
    const open = document.getElementById('photo-enquiry-open');
    const form = document.getElementById('photo-enquiry-form');
    const type = form.elements.namedItem('upload_type');
    const file = document.getElementById('photo-file');
    const camera = document.getElementById('photo-camera');
    const cameraOpen = document.getElementById('photo-camera-open');
    const cameraPreview = document.getElementById('photo-camera-preview');
    const cameraVideo = document.getElementById('photo-camera-video');
    const cameraCapture = document.getElementById('photo-camera-capture');
    const cameraNative = document.getElementById('photo-camera-native');
    const cameraStatus = document.getElementById('photo-camera-status');
    const fileLabel = document.getElementById('photo-file-label');
    const fileName = document.getElementById('photo-file-name');
    const locate = document.getElementById('photo-locate');
    const removeLocation = document.getElementById('photo-remove-location');
    const status = document.getElementById('photo-location-status');
    const latitude = document.getElementById('photo-latitude');
    const longitude = document.getElementById('photo-longitude');
    const submit = form.querySelector('[type="submit"]');
    const success = document.getElementById('photo-upload-success');
    let cameraAttempt = 0;

    if (success) {
        const reference = document.getElementById('photo-reference-number');
        const copyStatus = document.getElementById('photo-reference-status');
        document.getElementById('photo-copy-reference').addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(reference.textContent.trim());
                copyStatus.textContent = 'Reference number copied.';
            } catch {
                const selection = window.getSelection();
                if (selection) {
                    const range = document.createRange();
                    range.selectNodeContents(reference);
                    selection.removeAllRanges();
                    selection.addRange(range);
                }
                copyStatus.textContent = 'Copy the number manually or take a screenshot.';
            }
        });
    }

    open.hidden = false;
    open.addEventListener('click', () => {
        if (success && !success.hidden) {
            success.hidden = true;
            document.getElementById('photo-dialog-title').textContent = 'Send a photo';
            form.hidden = false;
        }
        dialog.showModal();
    });
    document.getElementById('photo-enquiry-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        stopCamera();
        cameraStatus.textContent = '';
        cameraNative.hidden = true;
        open.focus({ preventScroll: true });
    });

    if (dialog.hasAttribute('data-auto-open')) dialog.showModal();

    function checkFile() {
        const acceptsPdf = type.value === 'prescription';
        file.accept = 'image/jpeg,image/png,image/webp' + (acceptsPdf ? ',application/pdf' : '');
        fileLabel.textContent = acceptsPdf ? 'Choose photo or PDF' : 'Choose photo';
        const chosen = file.files[0];
        fileName.textContent = chosen?.name ?? '';
        let message = '';
        if (chosen?.size > 8 * 1024 * 1024) {
            message = 'Choose a file that is 8 MB or smaller.';
        } else if (!acceptsPdf && chosen?.type === 'application/pdf') {
            message = 'Choose a photo. PDF is only accepted for prescriptions.';
        }
        file.setCustomValidity(message);
    }

    function stopCamera() {
        cameraAttempt++;
        cameraVideo.srcObject?.getTracks().forEach(track => track.stop());
        cameraVideo.srcObject = null;
        cameraPreview.hidden = true;
        cameraCapture.disabled = true;
        cameraOpen.disabled = false;
    }

    function openNativeCamera() {
        cameraStatus.textContent = 'If a file picker opens, choose Camera when available.';
        camera.value = '';
        camera.click();
    }

    function showCameraFallback(message) {
        stopCamera();
        cameraStatus.textContent = message;
        cameraNative.hidden = false;
        cameraNative.focus();
    }

    form.addEventListener('change', event => {
        if (event.target.name === 'upload_type') checkFile();
    });
    file.addEventListener('change', () => {
        if (file.files.length) {
            stopCamera();
            cameraStatus.textContent = '';
            cameraNative.hidden = true;
        }
        checkFile();
    });
    cameraOpen.addEventListener('click', async () => {
        if (!navigator.mediaDevices?.getUserMedia || typeof DataTransfer !== 'function') {
            openNativeCamera();
            return;
        }

        const attempt = ++cameraAttempt;
        cameraOpen.disabled = true;
        cameraPreview.hidden = false;
        cameraNative.hidden = true;
        cameraStatus.textContent = 'Waiting for camera access…';
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } }, audio: false,
            });
            if (attempt !== cameraAttempt || !dialog.open) {
                stream.getTracks().forEach(track => track.stop());
                return;
            }
            cameraVideo.srcObject = stream;
            await cameraVideo.play();
            if (attempt !== cameraAttempt || !dialog.open) return;
            cameraStatus.textContent = '';
            cameraCapture.disabled = false;
            cameraCapture.focus();
        } catch (error) {
            if (attempt !== cameraAttempt || !dialog.open) return;
            const message = error.name === 'NotAllowedError'
                ? 'Camera access was blocked. Allow camera access or try the device picker.'
                : 'Live camera unavailable. Try the device picker or choose a photo.';
            showCameraFallback(message);
        }
    });
    cameraCapture.addEventListener('click', () => {
        const attempt = cameraAttempt;
        const canvas = document.createElement('canvas');
        canvas.width = cameraVideo.videoWidth;
        canvas.height = cameraVideo.videoHeight;
        const context = canvas.getContext('2d');
        if (!canvas.width || !canvas.height || !context) {
            showCameraFallback('Could not capture the image. Try the device picker.');
            return;
        }
        cameraCapture.disabled = true;
        context.drawImage(cameraVideo, 0, 0);
        canvas.toBlob(blob => {
            if (attempt !== cameraAttempt || !dialog.open) return;
            if (!blob) {
                showCameraFallback('Could not save the image. Try the device picker.');
                return;
            }
            const files = new DataTransfer();
            files.items.add(new File([blob], 'camera-photo.jpg', { type: 'image/jpeg' }));
            file.files = files.files;
            checkFile();
            stopCamera();
            cameraStatus.textContent = 'Photo ready to send.';
            cameraOpen.focus();
        }, 'image/jpeg', .9);
    });
    document.getElementById('photo-camera-cancel').addEventListener('click', () => {
        stopCamera();
        cameraStatus.textContent = '';
        cameraOpen.focus();
    });
    cameraNative.addEventListener('click', openNativeCamera);
    camera.addEventListener('change', () => {
        if (!camera.files.length) return;
        file.files = camera.files;
        checkFile();
        cameraNative.hidden = true;
        cameraStatus.textContent = 'Photo selected.';
        cameraOpen.focus();
    });
    checkFile();

    locate.addEventListener('click', () => {
        if (!window.isSecureContext || !navigator.geolocation) {
            status.textContent = 'Location is unavailable. You can still send your photo.';
            return;
        }

        locate.disabled = true;
        submit.disabled = true;
        status.textContent = 'Getting your current location…';
        navigator.geolocation.getCurrentPosition(({ coords }) => {
            latitude.value = coords.latitude.toFixed(6);
            longitude.value = coords.longitude.toFixed(6);
            removeLocation.hidden = false;
            locate.hidden = true;
            locate.disabled = false;
            submit.disabled = false;
            status.textContent = 'Location added';
            removeLocation.focus();
        }, () => {
            locate.disabled = false;
            submit.disabled = false;
            status.textContent = 'Location unavailable. You can still send your photo.';
        }, { timeout: 10000, maximumAge: 0 });
    });

    removeLocation.addEventListener('click', () => {
        latitude.value = '';
        longitude.value = '';
        removeLocation.hidden = true;
        locate.hidden = false;
        locate.focus();
        status.textContent = 'Location removed.';
    });

    form.addEventListener('submit', () => {
        stopCamera();
        submit.disabled = true;
        submit.textContent = 'Sending…';
    });

    window.addEventListener('pagehide', stopCamera);
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            submit.disabled = false;
            submit.textContent = 'Send to pharmacy';
        }
    });
})();
