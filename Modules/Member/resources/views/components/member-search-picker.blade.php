@props([
    'id',
    'endpoint',
    'label' => 'Search members',
    'placeholder' => 'Search by name, email, phone or membership number',
    'minimumLength' => 2,
    'resultLimit' => 10,
])

<div wire:ignore class="member-search-picker relative w-full" data-member-search-picker data-picker-id="{{ $id }}" data-endpoint="{{ $endpoint }}" data-minimum-length="{{ $minimumLength }}" data-result-limit="{{ $resultLimit }}">
    <label for="{{ $id }}" class="block text-sm font-medium text-gray-700">{{ $label }}</label>
    <div class="relative mt-1">
        <input id="{{ $id }}" type="search" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="{{ $id }}-results" data-member-search-input placeholder="{{ $placeholder }}" class="block w-full rounded-lg border-gray-300 pr-10 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
        <button type="button" data-member-search-clear class="absolute inset-y-0 right-2 hidden items-center px-2 text-lg text-gray-500 hover:text-gray-900" aria-label="Clear selected member">×</button>
    </div>
    <div id="{{ $id }}-results" data-member-search-results role="listbox" class="absolute z-40 mt-1 hidden max-h-64 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg"></div>
    <p data-member-search-status class="mt-1 text-xs text-gray-500" role="status" aria-live="polite"></p>
</div>

@once
<script>
(() => {
    if (window.__saflivoMemberSearchPickerLoaded) return;
    window.__saflivoMemberSearchPickerLoaded = true;

    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, character => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[character]));
    const pending = new WeakMap();
    const versions = new WeakMap();

    const emit = (picker, eventName, member = null) => picker.dispatchEvent(new CustomEvent(eventName, {
        bubbles: true,
        detail: { pickerId: picker.dataset.pickerId, member }
    }));

    const resetPicker = picker => {
        const input = picker.querySelector('[data-member-search-input]');
        const results = picker.querySelector('[data-member-search-results]');
        const status = picker.querySelector('[data-member-search-status]');
        const clear = picker.querySelector('[data-member-search-clear]');
        if (pending.has(input)) clearTimeout(pending.get(input));
        versions.set(input, (versions.get(input) || 0) + 1);
        input.value = '';
        input.dataset.selectedMemberId = '';
        input.setAttribute('aria-expanded', 'false');
        results.innerHTML = '';
        results.classList.add('hidden');
        status.textContent = '';
        clear.classList.add('hidden');
        clear.classList.remove('inline-flex');
    };

    const renderResults = (picker, members) => {
        const results = picker.querySelector('[data-member-search-results]');
        const input = picker.querySelector('[data-member-search-input]');
        if (!members.length) {
            results.innerHTML = '<p class="px-3 py-3 text-sm text-gray-500">No matching members found.</p>';
        } else {
            results.innerHTML = members.map((member, index) => {
                const name = member.name || 'Unnamed member';
                const initial = escapeHtml(name.trim().charAt(0).toUpperCase() || '?');
                const photo = member.photo_url
                    ? `<img src="${escapeHtml(member.photo_url)}" alt="" loading="lazy" class="h-10 w-10 shrink-0 rounded-full bg-gray-100 object-cover" onerror="this.hidden=true;this.nextElementSibling.hidden=false">`
                    : '';
                return `<button type="button" role="option" aria-selected="false" data-member-index="${index}" class="flex w-full items-center gap-3 border-b border-gray-100 px-3 py-2 text-left last:border-b-0 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">
                    ${photo}<span ${photo ? 'hidden' : ''} class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gray-100 text-sm font-semibold text-gray-600">${initial}</span>
                    <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium text-gray-900">${escapeHtml(name)}</span>
                    <span class="block truncate text-xs text-gray-600">${escapeHtml(member.email || member.phone || 'No contact details')}</span>
                    <span class="block text-xs text-gray-500">${escapeHtml(member.membership_number || 'No membership number')}${member.unit ? ` · ${escapeHtml(member.unit)}` : ''}</span></span>
                </button>`;
            }).join('');
        }
        results.classList.remove('hidden');
        input.setAttribute('aria-expanded', 'true');
        results.querySelectorAll('[data-member-index]').forEach(button => button.addEventListener('click', () => {
            const member = members[Number(button.dataset.memberIndex)];
            const input = picker.querySelector('[data-member-search-input]');
            const clear = picker.querySelector('[data-member-search-clear]');
            const results = picker.querySelector('[data-member-search-results]');
            const status = picker.querySelector('[data-member-search-status]');
            input.value = `${member.name || 'Unnamed member'} · ${member.membership_number || `Member #${member.id}`}`;
            input.dataset.selectedMemberId = String(member.id);
            input.setAttribute('aria-expanded', 'false');
            results.innerHTML = '';
            results.classList.add('hidden');
            clear.classList.remove('hidden');
            clear.classList.add('inline-flex');
            status.textContent = 'Member selected.';
            emit(picker, 'member-search:selected', member);
        }));
    };

    const search = picker => {
        const input = picker.querySelector('[data-member-search-input]');
        const results = picker.querySelector('[data-member-search-results]');
        const status = picker.querySelector('[data-member-search-status]');
        const clear = picker.querySelector('[data-member-search-clear]');
        if (pending.has(input)) clearTimeout(pending.get(input));
        if (input.dataset.selectedMemberId) {
            input.dataset.selectedMemberId = '';
            clear.classList.add('hidden');
            clear.classList.remove('inline-flex');
            emit(picker, 'member-search:cleared');
        }
        const term = input.value.trim();
        const minimumLength = Number(picker.dataset.minimumLength || 2);
        const numericOnly = /^[0-9,]+$/.test(term);
        const version = (versions.get(input) || 0) + 1;
        versions.set(input, version);
        if (term.length < minimumLength && !numericOnly) {
            results.innerHTML = '';
            results.classList.add('hidden');
            input.setAttribute('aria-expanded', 'false');
            status.textContent = term ? `Enter at least ${minimumLength} characters.` : '';
            return;
        }
        status.textContent = 'Searching members…';
        results.innerHTML = '<p class="px-3 py-3 text-sm text-gray-500"><span class="mr-2 inline-block h-3 w-3 animate-spin rounded-full border-2 border-gray-300 border-t-indigo-600 align-middle"></span>Searching…</p>';
        results.classList.remove('hidden');
        pending.set(input, setTimeout(async () => {
            const controller = new AbortController();
            picker._memberSearchController?.abort();
            picker._memberSearchController = controller;
            try {
                const url = new URL(picker.dataset.endpoint, window.location.origin);
                url.searchParams.set('search', term);
                url.searchParams.set('limit', picker.dataset.resultLimit || '10');
                const response = await fetch(url.toString(), { method: 'GET', credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: controller.signal });
                const body = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(body.message || Object.values(body.errors || {}).flat().join(' ') || `Search failed (${response.status})`);
                if (versions.get(input) !== version || input.value.trim() !== term) return;
                renderResults(picker, Array.isArray(body.data) ? body.data : (body.data?.data || []));
                status.textContent = '';
            } catch (error) {
                if (error.name === 'AbortError' || versions.get(input) !== version) return;
                results.innerHTML = '<p class="px-3 py-3 text-sm text-red-600">Member search failed. Please try again.</p>';
                status.textContent = error.message || 'Member search failed.';
            }
        }, 220));
    };

    document.addEventListener('input', event => {
        if (event.target.matches('[data-member-search-input]')) search(event.target.closest('[data-member-search-picker]'));
    });
    document.addEventListener('click', event => {
        const clear = event.target.closest('[data-member-search-clear]');
        if (clear) {
            const picker = clear.closest('[data-member-search-picker]');
            const input = picker.querySelector('[data-member-search-input]');
            resetPicker(picker);
            emit(picker, 'member-search:cleared');
            input.focus();
            return;
        }
        document.querySelectorAll('[data-member-search-picker]').forEach(picker => {
            if (!picker.contains(event.target)) {
                picker.querySelector('[data-member-search-results]')?.classList.add('hidden');
                picker.querySelector('[data-member-search-input]')?.setAttribute('aria-expanded', 'false');
            }
        });
    });
    document.addEventListener('member-search:reset', event => {
        document.querySelectorAll('[data-member-search-picker]').forEach(picker => {
            if (picker.dataset.pickerId === event.detail?.pickerId) resetPicker(picker);
        });
    });
})();
</script>
@endonce
