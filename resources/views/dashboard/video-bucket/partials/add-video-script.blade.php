<script>
    (() => {
        const form = document.getElementById('addBucketVideoForm');
        const videoInput = form.querySelector('#video');
        const videoPathInput = form.querySelector('#uploadedVideoPath');
        const submitButton = form.querySelector('button[type="submit"]');
        const progress = form.querySelector('.upload-progress');
        const status = form.querySelector('.upload-progress-status');
        const bar = form.querySelector('.upload-progress-bar');
        const label = form.querySelector('.upload-progress-label');
        const uploadUrl = @json(route('video-bucket.upload-video'));
        const maxVideoBytes = 512000 * 1024;
        let activeUpload = null;

        const showProgress = (message, percent, failed = false) => {
            progress.classList.remove('hidden');
            status.textContent = message;
            status.classList.toggle('text-red-700', failed);
            status.classList.toggle('text-indigo-900', !failed);
            label.textContent = failed ? '' : `${percent}%`;
            bar.style.width = `${percent}%`;
        };

        const failUpload = (message) => {
            activeUpload = null;
            videoInput.value = '';
            showProgress(message, 0, true);
        };

        const serverMessage = (xhr) => {
            if (xhr.status === 413) {
                return 'The server does not accept videos this large.';
            }

            if (xhr.status === 419 || (xhr.status === 200 && !xhr.response)) {
                return 'Your session has expired. Reload the page and log in again.';
            }

            return Object.values(xhr.response?.errors ?? {})[0]?.[0]
                ?? (xhr.status === 422 ? xhr.response?.message : null)
                ?? 'Upload failed. Please choose the video again.';
        };

        const uploadVideo = (file) => {
            const xhr = new XMLHttpRequest();
            const data = new FormData();
            data.append('video_size', file.size);
            data.append('video', file);

            activeUpload = xhr;
            showProgress(`Uploading ${file.name}...`, 0);

            xhr.upload.addEventListener('progress', (event) => {
                if (activeUpload !== xhr || !event.lengthComputable) {
                    return;
                }

                const percent = Math.min(99, Math.floor((event.loaded / event.total) * 100));
                showProgress(event.loaded === event.total ? 'Checking the uploaded video...' : `Uploading ${file.name}...`, percent);
            });

            xhr.addEventListener('load', () => {
                if (activeUpload !== xhr) {
                    return;
                }

                const videoPath = xhr.response?.data?.video_path;

                if (xhr.status !== 200 || !videoPath) {
                    failUpload(serverMessage(xhr));
                    return;
                }

                activeUpload = null;
                videoPathInput.value = videoPath;
                submitButton.disabled = false;
                showProgress('Video fully uploaded. You can now add it to the bucket.', 100);
            });

            xhr.addEventListener('error', () => {
                if (activeUpload === xhr) {
                    failUpload('Connection lost before the video was fully uploaded. Please choose it again.');
                }
            });

            xhr.open('POST', uploadUrl);
            xhr.responseType = 'json';
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-CSRF-TOKEN', form.querySelector('input[name="_token"]').value);
            xhr.send(data);
        };

        // The video is sent on its own, so keep the file out of the final form submit.
        videoInput.removeAttribute('name');
        videoInput.required = false;
        submitButton.disabled = videoPathInput.value === '';

        if (videoPathInput.value !== '') {
            showProgress('Video already uploaded. Choose a thumbnail to add it to the bucket.', 100);
        }

        videoInput.addEventListener('change', () => {
            const previousUpload = activeUpload;
            const file = videoInput.files[0];

            activeUpload = null;
            previousUpload?.abort();
            videoPathInput.value = '';
            submitButton.disabled = true;

            if (!file) {
                progress.classList.add('hidden');
                return;
            }

            if (file.size > maxVideoBytes) {
                failUpload('The video is larger than 500MB.');
                return;
            }

            uploadVideo(file);
        });

        form.addEventListener('submit', (event) => {
            if (videoPathInput.value === '') {
                event.preventDefault();
                return;
            }

            submitButton.disabled = true;
        });
    })();
</script>
