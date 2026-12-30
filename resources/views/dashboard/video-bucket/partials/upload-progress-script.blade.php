<script>
    document.querySelectorAll('.js-upload-progress-form').forEach((form) => {
        const progress = form.querySelector('.upload-progress');
        const bar = form.querySelector('.upload-progress-bar');
        const label = form.querySelector('.upload-progress-label');
        const submitButton = form.querySelector('button[type="submit"]');

        const resetButton = () => {
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.classList.remove('opacity-70', 'cursor-not-allowed');
            }
        };

        form.addEventListener('submit', (event) => {
            if (!window.XMLHttpRequest || !progress || !bar || !label) {
                return;
            }

            event.preventDefault();

            const xhr = new XMLHttpRequest();

            progress.classList.remove('hidden');
            bar.style.width = '0%';
            label.textContent = '0%';

            if (submitButton) {
                submitButton.disabled = true;
                submitButton.classList.add('opacity-70', 'cursor-not-allowed');
            }

            xhr.upload.addEventListener('progress', (progressEvent) => {
                if (!progressEvent.lengthComputable) {
                    return;
                }

                const percent = Math.round((progressEvent.loaded / progressEvent.total) * 100);
                bar.style.width = `${percent}%`;
                label.textContent = `${percent}%`;
            });

            xhr.addEventListener('load', () => {
                if (xhr.status >= 200 && xhr.status < 400) {
                    window.location.href = xhr.responseURL || form.action;
                    return;
                }

                label.textContent = 'Upload failed';
                resetButton();
            });

            xhr.addEventListener('error', () => {
                label.textContent = 'Upload failed';
                resetButton();
            });

            xhr.open('POST', form.action);
            xhr.send(new FormData(form));
        });
    });
</script>
