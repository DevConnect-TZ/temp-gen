{{--
    Picker for gallery templates (7, 8, 9): choose and order videos from the shared video bucket.

    @param \Illuminate\Support\Collection<int, \App\Models\BucketVideo> $bucketVideos
    @param array<int, int> $selectedBucketVideoIds  ordered ids already chosen
    @param bool $hasLegacyVideos  whether the page still shows its own uploaded videos
    @param bool $hidden  start hidden (create form toggles it with the template choice)
--}}
<div
    id="bongoSlotsSection"
    data-bucket-picker
    data-selected='@json(array_values($selectedBucketVideoIds))'
    data-legacy="{{ $hasLegacyVideos ? 'true' : 'false' }}"
    class="{{ $hidden ? 'hidden' : '' }} space-y-5"
>
    <p class="text-sm text-gray-600">
        Click videos from the <a href="{{ route('video-bucket.index') }}" class="text-indigo-600 font-medium hover:underline" target="_blank">Video Bucket</a> to add them. They play on the page in the order listed under "Selected videos".
    </p>

    @if ($hasLegacyVideos)
        <div class="p-4 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">
            This page still shows its own uploaded videos. Leave the selection empty to keep them, or pick bucket videos to replace them. The old files are deleted when you save.
        </div>
    @endif

    @if ($bucketVideos->isEmpty())
        <div class="p-6 border-2 border-dashed border-gray-300 rounded-lg text-center">
            <p class="text-sm font-medium text-gray-900">The video bucket is empty.</p>
            <p class="text-xs text-gray-600 mt-1">
                <a href="{{ route('video-bucket.index') }}" class="text-indigo-600 font-medium hover:underline" target="_blank">Upload videos to the bucket</a>, then reload this page.
            </p>
        </div>
    @else
        <div>
            <h3 class="text-sm font-semibold text-gray-900">Selected videos (<span data-selected-count>0</span>)</h3>
            <p data-selected-empty class="text-xs text-gray-500 mt-1">No videos selected yet.</p>
            <ol data-selected-list class="mt-2 space-y-2"></ol>
        </div>

        <div>
            <input
                type="search"
                data-bucket-search
                placeholder="Search bucket videos..."
                class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm text-gray-900 placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
            >
            <div data-bucket-grid class="mt-3 grid grid-cols-2 sm:grid-cols-3 gap-3 max-h-[28rem] overflow-y-auto p-1">
                @foreach ($bucketVideos as $bucketVideo)
                    <button
                        type="button"
                        data-bucket-video="{{ $bucketVideo->id }}"
                        data-name="{{ $bucketVideo->name }}"
                        data-thumb="{{ $bucketVideo->thumbnail_url }}"
                        class="relative text-left border border-gray-200 rounded-lg overflow-hidden hover:border-indigo-400 transition focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    >
                        <img src="{{ $bucketVideo->thumbnail_url }}" alt="" class="w-full aspect-video object-cover bg-gray-900" loading="lazy">
                        <span class="block px-2 py-1.5 text-xs font-medium text-gray-900 truncate">{{ $bucketVideo->name }}</span>
                        <span data-badge class="hidden absolute top-1.5 right-1.5 min-w-6 h-6 px-1.5 rounded-full bg-indigo-600 text-white text-xs font-bold flex items-center justify-center"></span>
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    <div data-hidden-inputs></div>
    <p id="bongoSlotsError" class="hidden text-xs font-medium text-red-600"></p>
</div>

<script>
    (() => {
        const root = document.querySelector('[data-bucket-picker]');
        if (!root) {
            return;
        }

        const grid = root.querySelector('[data-bucket-grid]');
        const list = root.querySelector('[data-selected-list]');
        const emptyNote = root.querySelector('[data-selected-empty]');
        const countLabel = root.querySelector('[data-selected-count]');
        const hiddenInputs = root.querySelector('[data-hidden-inputs]');
        const search = root.querySelector('[data-bucket-search]');
        const videos = new Map();

        root.querySelectorAll('[data-bucket-video]').forEach((card) => {
            videos.set(card.dataset.bucketVideo, { name: card.dataset.name, thumb: card.dataset.thumb, card });
        });

        let selected = JSON.parse(root.dataset.selected || '[]').map(String).filter((id) => videos.has(id));

        function actionButton(label, action, id, disabled) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.dataset.action = action;
            button.dataset.id = id;
            button.disabled = disabled;
            button.className = 'px-2 py-1 text-xs font-medium rounded border border-gray-300 text-gray-700 hover:bg-gray-100 disabled:opacity-40 disabled:cursor-not-allowed';
            return button;
        }

        function render() {
            hiddenInputs.innerHTML = '';
            selected.forEach((id) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'bucket_video_ids[]';
                input.value = id;
                hiddenInputs.appendChild(input);
            });

            if (!list) {
                return;
            }

            countLabel.textContent = String(selected.length);
            emptyNote.classList.toggle('hidden', selected.length > 0);
            list.innerHTML = '';

            selected.forEach((id, index) => {
                const video = videos.get(id);
                const item = document.createElement('li');
                item.className = 'flex items-center gap-3 p-2 border border-gray-200 rounded-lg bg-gray-50';

                const position = document.createElement('span');
                position.className = 'w-6 text-center text-xs font-bold text-indigo-700';
                position.textContent = String(index + 1);

                const thumb = document.createElement('img');
                thumb.src = video.thumb;
                thumb.alt = '';
                thumb.className = 'w-16 h-9 flex-none rounded object-cover bg-gray-900';

                const name = document.createElement('span');
                name.className = 'flex-1 min-w-0 text-sm text-gray-900 truncate';
                name.textContent = video.name;

                const controls = document.createElement('span');
                controls.className = 'flex gap-1';
                controls.append(
                    actionButton('↑', 'up', id, index === 0),
                    actionButton('↓', 'down', id, index === selected.length - 1),
                    actionButton('Remove', 'remove', id, false)
                );

                item.append(position, thumb, name, controls);
                list.appendChild(item);
            });

            videos.forEach((video, id) => {
                const position = selected.indexOf(id);
                const badge = video.card.querySelector('[data-badge]');
                video.card.classList.toggle('ring-2', position !== -1);
                video.card.classList.toggle('ring-indigo-600', position !== -1);
                badge.classList.toggle('hidden', position === -1);
                badge.textContent = position === -1 ? '' : String(position + 1);
            });
        }

        function move(id, offset) {
            const from = selected.indexOf(id);
            const to = from + offset;
            if (from === -1 || to < 0 || to >= selected.length) {
                return;
            }
            [selected[from], selected[to]] = [selected[to], selected[from]];
            render();
        }

        grid?.addEventListener('click', (event) => {
            const card = event.target.closest('[data-bucket-video]');
            if (!card) {
                return;
            }
            const id = card.dataset.bucketVideo;
            selected = selected.includes(id) ? selected.filter((selectedId) => selectedId !== id) : [...selected, id];
            render();
        });

        list?.addEventListener('click', (event) => {
            const button = event.target.closest('[data-action]');
            if (!button) {
                return;
            }
            if (button.dataset.action === 'up') {
                move(button.dataset.id, -1);
            } else if (button.dataset.action === 'down') {
                move(button.dataset.id, 1);
            } else {
                selected = selected.filter((id) => id !== button.dataset.id);
                render();
            }
        });

        search?.addEventListener('input', () => {
            const term = search.value.trim().toLowerCase();
            videos.forEach((video) => {
                video.card.classList.toggle('hidden', term !== '' && !video.name.toLowerCase().includes(term));
            });
        });

        window.bucketPicker = {
            count: () => selected.length,
            hasLegacyVideos: root.dataset.legacy === 'true',
        };

        render();
    })();
</script>
