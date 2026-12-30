@component('core::layouts.organization-admin', ['layoutOrganization' => $organization])
@php
    $user = $memberRecord->user;
    $details = $user?->details;
    $addresses = old('addresses', $user?->addresses?->toArray() ?? []);
    if (count($addresses) === 0) {
        $addresses = [['address_type' => 'home', 'address_line_1' => '', 'address_line_2' => '', 'locality' => '', 'city' => '', 'state' => '', 'postal_code' => '', 'country' => '', 'is_primary' => true]];
    }
    $phoneNumbers = old('phone_numbers', $user?->phoneNumbers?->map(fn ($phone) => [
        'id' => $phone->id, 'type' => $phone->type, 'label' => $phone->label,
        'phone' => $phone->phone_e164, 'country_iso2' => $phone->country_iso2 ?: 'IN',
        'extension' => $phone->extension, 'is_primary' => $phone->is_primary,
    ])->toArray() ?? []);
    $emergencyContacts = old('emergency_contacts', $user?->emergencyContacts?->map(fn ($contact) => [
        'id' => $contact->id, 'contact_name' => $contact->contact_name, 'relationship' => $contact->relationship,
        'phone' => $contact->phone_e164, 'country_iso2' => $contact->country_iso2 ?: 'IN',
        'extension' => $contact->extension, 'is_primary' => $contact->is_primary, 'notes' => $contact->notes,
    ])->toArray() ?? []);
    $nationalNumber = static function ($number, $iso) use ($callingCodes): string {
        $number = trim((string) $number);
        if ($number === '') return '';
        if (str_starts_with($number, '+')) {
            try {
                $parsed = \libphonenumber\PhoneNumberUtil::getInstance()->parse($number, null);
                return (string) $parsed->getNationalNumber();
            } catch (\Throwable) {
                return preg_replace('/^\+?[0-9]{1,3}[ .()-]*/', '', $number);
            }
        }
        $callingCode = (string) ($callingCodes[strtoupper((string) $iso)] ?? '');
        $digits = preg_replace('/\D+/', '', $number);
        if ($callingCode !== '' && str_starts_with($digits, $callingCode) && strlen($digits) > strlen($callingCode)) {
            return substr($digits, strlen($callingCode));
        }
        return $number;
    };
@endphp
<div class="mx-auto max-w-5xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
    <div>
        <a href="{{ route('member.profile', $memberRecord->id) }}" class="text-sm font-medium text-slate-600 hover:text-slate-900">&larr; Back to member profile</a>
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Edit member profile</h1>
        <p class="mt-1 text-sm text-slate-500">Update the member’s core personal and contact details. Membership, dependant and Saradhi details are managed separately.</p>
    </div>

    @if (session('status'))
        <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-semibold">Please correct the following errors:</p>
            <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" autocomplete="off" enctype="multipart/form-data" action="{{ route('member.profile.update', $memberRecord->id) }}" class="space-y-6">
        @csrf
        @method('PUT')

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-bold text-slate-900">Profile photo</h2>
            <div class="mt-4 flex flex-wrap items-center gap-5">
                <div class="flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-full border border-slate-200 bg-slate-100">
                    <img id="profilePhotoThumbnail" src="{{ $profilePhotoUrl ?: '' }}" alt="Profile photo preview" class="h-full w-full object-cover {{ $profilePhotoUrl ? '' : 'hidden' }}">
                    <span id="profilePhotoInitial" class="text-2xl font-bold text-slate-500 {{ $profilePhotoUrl ? 'hidden' : '' }}">{{ strtoupper(mb_substr($user?->name ?? '?', 0, 1)) }}</span>
                </div>
                <div class="min-w-0 flex-1">
                    <label for="photo" class="block text-sm font-medium text-slate-700">Choose a new photo</label>
                    <input id="photo" name="photo" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="mt-2 block w-full text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:font-semibold">
                    <p class="mt-1 text-xs text-slate-500">JPG, PNG or WebP; maximum 5 MB. You can crop the photo before saving. Leave empty to keep the current photo.</p>
                    @error('photo')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    <p id="photoCropError" class="mt-2 hidden text-sm text-red-600" role="alert"></p>
                </div>
            </div>
        </section>

        <div id="photoCropModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/70 p-4" role="dialog" aria-modal="true" aria-labelledby="photoCropTitle">
            <div class="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="photoCropTitle" class="text-lg font-bold text-slate-900">Crop profile photo</h2>
                        <p class="mt-1 text-sm text-slate-500">Drag the image to reposition it, then adjust zoom.</p>
                    </div>
                    <button type="button" id="photoCropCancelTop" class="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100" aria-label="Cancel crop">✕</button>
                </div>
                <div class="mt-4 flex justify-center">
                    <canvas id="photoCropCanvas" width="280" height="280" class="h-[280px] w-[280px] max-w-full touch-none cursor-move rounded-full bg-slate-100"></canvas>
                </div>
                <div class="mt-4">
                    <label for="photoCropZoom" class="flex items-center justify-between text-sm font-medium text-slate-700">
                        <span>Zoom</span><span id="photoCropZoomValue">1.0×</span>
                    </label>
                    <input id="photoCropZoom" type="range" min="1" max="3" step="0.05" value="1" class="mt-2 w-full">
                </div>
                <p class="mt-2 text-xs text-slate-500">The circular area shows how the photo will appear in the profile.</p>
                <div class="mt-5 flex justify-end gap-3">
                    <button type="button" id="photoCropCancel" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                    <button type="button" id="photoCropApply" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Use cropped photo</button>
                </div>
            </div>
        </div>

        <script>
        (() => {
            const input = document.getElementById('photo');
            const modal = document.getElementById('photoCropModal');
            const canvas = document.getElementById('photoCropCanvas');
            const ctx = canvas.getContext('2d');
            const zoomInput = document.getElementById('photoCropZoom');
            const zoomValue = document.getElementById('photoCropZoomValue');
            const applyButton = document.getElementById('photoCropApply');
            const cancelButtons = [
                document.getElementById('photoCropCancel'),
                document.getElementById('photoCropCancelTop')
            ];
            const thumbnail = document.getElementById('profilePhotoThumbnail');
            const initial = document.getElementById('profilePhotoInitial');
            const error = document.getElementById('photoCropError');
            const form = input?.form;
            if (!input || !modal || !canvas || !ctx || !form) return;

            const size = canvas.width;
            let sourceImage = null;
            let sourceFile = null;
            let scale = 1;
            let offsetX = 0;
            let offsetY = 0;
            let baseScale = 1;
            let drag = null;
            let previousObjectUrl = null;
            let thumbnailObjectUrl = null;

            function clampOffsets() {
                const width = sourceImage.naturalWidth * scale;
                const height = sourceImage.naturalHeight * scale;
                offsetX = Math.min(0, Math.max(size - width, offsetX));
                offsetY = Math.min(0, Math.max(size - height, offsetY));
            }

            function drawCrop() {
                if (!sourceImage) return;
                clampOffsets();
                ctx.clearRect(0, 0, size, size);
                ctx.fillStyle = '#f1f5f9';
                ctx.fillRect(0, 0, size, size);
                ctx.drawImage(sourceImage, offsetX, offsetY,
                    sourceImage.naturalWidth * scale,
                    sourceImage.naturalHeight * scale);
                zoomValue.textContent = `${Number(zoomInput.value).toFixed(2).replace(/0$/, '').replace(/\.$/, '')}×`;
            }

            function openCrop(file) {
                sourceFile = file;
                if (previousObjectUrl) URL.revokeObjectURL(previousObjectUrl);
                previousObjectUrl = URL.createObjectURL(file);
                const image = new Image();
                image.onload = () => {
                    sourceImage = image;
                    baseScale = Math.max(size / image.naturalWidth, size / image.naturalHeight);
                    zoomInput.value = '1';
                    scale = baseScale;
                    offsetX = (size - image.naturalWidth * scale) / 2;
                    offsetY = (size - image.naturalHeight * scale) / 2;
                    error.classList.add('hidden');
                    drawCrop();
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    document.body.classList.add('overflow-hidden');
                };
                image.onerror = () => {
                    error.textContent = 'This image could not be opened. Please choose another image.';
                    error.classList.remove('hidden');
                    input.value = '';
                };
                image.src = previousObjectUrl;
            }

            function closeCrop() {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                document.body.classList.remove('overflow-hidden');
                sourceImage = null;
                drag = null;
            }

            input.addEventListener('change', () => {
                const file = input.files?.[0];
                if (!file) return;
                if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
                    error.textContent = 'Choose a JPG, PNG or WebP image up to 5 MB.';
                    error.classList.remove('hidden');
                    input.value = '';
                    return;
                }
                openCrop(file);
            });

            zoomInput.addEventListener('input', () => {
                if (!sourceImage) return;
                const oldScale = scale;
                const centerX = size / 2;
                const centerY = size / 2;
                const ratio = Number(zoomInput.value) / (oldScale / baseScale);
                scale = baseScale * Number(zoomInput.value);
                offsetX = centerX - (centerX - offsetX) * (scale / oldScale);
                offsetY = centerY - (centerY - offsetY) * (scale / oldScale);
                drawCrop();
            });

            canvas.addEventListener('pointerdown', (event) => {
                if (!sourceImage) return;
                canvas.setPointerCapture(event.pointerId);
                drag = { x: event.clientX, y: event.clientY, offsetX, offsetY };
            });
            canvas.addEventListener('pointermove', (event) => {
                if (!drag) return;
                offsetX = drag.offsetX + event.clientX - drag.x;
                offsetY = drag.offsetY + event.clientY - drag.y;
                drawCrop();
            });
            canvas.addEventListener('pointerup', () => { drag = null; });
            canvas.addEventListener('pointercancel', () => { drag = null; });

            cancelButtons.forEach(button => button?.addEventListener('click', () => {
                closeCrop();
                input.value = '';
            }));

            applyButton.addEventListener('click', () => {
                if (!sourceImage || !sourceFile) return;
                const outputSize = 512;
                const output = document.createElement('canvas');
                output.width = outputSize;
                output.height = outputSize;
                const outputContext = output.getContext('2d');
                const factor = outputSize / size;
                outputContext.drawImage(
                    sourceImage,
                    offsetX * factor,
                    offsetY * factor,
                    sourceImage.naturalWidth * scale * factor,
                    sourceImage.naturalHeight * scale * factor
                );
                output.toBlob((blob) => {
                    if (!blob) {
                        error.textContent = 'Unable to crop this image. Please try another photo.';
                        error.classList.remove('hidden');
                        return;
                    }
                    const croppedFile = new File([blob], (sourceFile.name.replace(/\.[^.]+$/, '') || 'profile-photo') + '.jpg', {
                        type: 'image/jpeg',
                        lastModified: Date.now()
                    });
                    const transfer = new DataTransfer();
                    transfer.items.add(croppedFile);
                    input.files = transfer.files;

                    if (thumbnailObjectUrl) URL.revokeObjectURL(thumbnailObjectUrl);
                    thumbnailObjectUrl = URL.createObjectURL(blob);
                    thumbnail.src = thumbnailObjectUrl;
                    thumbnail.classList.remove('hidden');
                    initial.classList.add('hidden');
                    closeCrop();
                }, 'image/jpeg', 0.92);
            });

            form.addEventListener('submit', (event) => {
                if (modal && !modal.classList.contains('hidden')) {
                    event.preventDefault();
                }
            });
        })();
        </script>

        <section class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-bold text-slate-900">Personal details</h2>
            <div class="grid gap-5 md:grid-cols-2">
                <div><label for="name" class="block text-sm font-medium text-slate-700">Full name *</label><input id="name" name="name" required maxlength="255" value="{{ old('name', $user?->name) }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                <div><label for="email" class="block text-sm font-medium text-slate-700">Email *</label><input id="email" name="email" type="email" required maxlength="255" value="{{ old('email', $user?->email) }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                <div><label for="first_name" class="block text-sm font-medium text-slate-700">First name</label><input id="first_name" name="first_name" value="{{ old('first_name', $details?->first_name) }}" maxlength="255" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                <div><label for="middle_name" class="block text-sm font-medium text-slate-700">Middle name</label><input id="middle_name" name="middle_name" value="{{ old('middle_name', $details?->middle_name) }}" maxlength="255" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                <div><label for="last_name" class="block text-sm font-medium text-slate-700">Last name</label><input id="last_name" name="last_name" value="{{ old('last_name', $details?->last_name) }}" maxlength="255" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                <div><label for="gender" class="block text-sm font-medium text-slate-700">Gender</label><select id="gender" name="gender" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Not provided</option>@foreach (['female'=>'Female','male'=>'Male','other'=>'Other','prefer_not_to_say'=>'Prefer not to say'] as $value=>$label)<option value="{{ $value }}" @selected(old('gender', $details?->gender) === $value)>{{ $label }}</option>@endforeach</select></div>
                <div><label for="date_of_birth" class="block text-sm font-medium text-slate-700">Date of birth</label><input id="date_of_birth" name="date_of_birth" type="date" max="{{ now()->toDateString() }}" value="{{ old('date_of_birth', $details?->date_of_birth?->format('Y-m-d')) }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@error('date_of_birth')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror</div>
                <div><label for="blood_group" class="block text-sm font-medium text-slate-700">Blood group</label><select id="blood_group" name="blood_group" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Not provided</option>@foreach (['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $group)<option value="{{ $group }}" @selected(old('blood_group', $details?->blood_group) === $group)>{{ $group }}</option>@endforeach</select></div>
            </div>
        </section>

        <style>
    /* Keep the country selector compact even when the admin theme applies width:100% to inputs. */
    .profile-phone-row { display:flex; align-items:stretch; gap:.625rem; width:100%; min-width:0; }
    .profile-country-control { position:relative; flex:0 0 8.5rem; width:8.5rem; min-width:8.5rem; }
    .profile-country-control > input { display:block; box-sizing:border-box; width:100% !important; min-width:0 !important; max-width:100% !important; height:2.75rem; padding:.625rem .75rem; border:1px solid #cbd5e1; border-radius:.5rem; background:#fff; color:#0f172a; font-size:.875rem; }
    .profile-national-number { display:block; box-sizing:border-box; width:min(100%, 24rem) !important; min-width:12rem !important; max-width:24rem !important; height:2.75rem; flex:0 1 24rem; padding:.625rem .75rem; border:1px solid #cbd5e1; border-radius:.5rem; background:#fff; color:#0f172a; font-size:.875rem; }
    .profile-country-menu { position:absolute; z-index:80; top:calc(100% + .25rem); left:0; width: min(20rem, 80vw); max-height:16rem; overflow-y:auto; border:1px solid #cbd5e1; border-radius:.5rem; background:#fff; box-shadow:0 10px 20px rgba(15,23,42,.14); }
    .profile-country-option { display:flex; justify-content:space-between; gap:.75rem; width:100%; padding:.6rem .75rem; text-align:left; font-size:.875rem; color:#0f172a; }
    .profile-country-option:hover, .profile-country-option[aria-selected="true"] { background:#f1f5f9; }
    @media (max-width:480px) { .profile-country-control { flex-basis:7.25rem; width:7.25rem; min-width:7.25rem; } .profile-national-number { min-width:0 !important; flex:1 1 0%; } }
</style>
<section class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-bold text-slate-900">Contact details</h2>
            <div class="space-y-5">
                <div>
                    <label for="phone_country_picker" class="block text-sm font-medium text-slate-700">Phone *</label>
                    <div class="profile-phone-row mt-1">
                        <div class="profile-country-control">
                            <input id="phone_country_picker" type="text" autocomplete="new-password" autocapitalize="off" autocorrect="off" spellcheck="false" data-lpignore="true" data-form-type="other" data-country-picker="phone_country_iso2" data-placeholder="Phone country" value="{{ $phoneCountry }} (+{{ $callingCodes[$phoneCountry] ?? '' }})" placeholder="Country" aria-label="Phone country and calling code" aria-expanded="false" aria-autocomplete="list" role="combobox">
                            <div class="profile-country-menu" role="listbox" hidden></div>
                        </div>
                        <select id="phone_country_iso2" name="phone_country_iso2" class="hidden" aria-hidden="true" tabindex="-1">
                            @foreach($countries as $iso=>$country)<option value="{{ $iso }}" @selected(strtoupper((string)$phoneCountry) === $iso)>{{ $iso }}</option>@endforeach
                        </select>
                        <input id="phone" name="phone" type="tel" autocomplete="off" data-lpignore="true" data-form-type="other" required maxlength="50" value="{{ $nationalNumber(old('phone', $user?->phone), $phoneCountry) }}" placeholder="Phone number" class="profile-national-number">
                    </div>
                    @error('phone')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="whatsapp_country_picker" class="block text-sm font-medium text-slate-700">WhatsApp</label>
                    <div class="profile-phone-row mt-1">
                        <div class="profile-country-control">
                            <input id="whatsapp_country_picker" type="text" autocomplete="new-password" autocapitalize="off" autocorrect="off" spellcheck="false" data-lpignore="true" data-form-type="other" data-country-picker="whatsapp_country_iso2" value="{{ $whatsappCountry }} (+{{ $callingCodes[$whatsappCountry] ?? '' }})" placeholder="Country" aria-label="WhatsApp country and calling code" aria-expanded="false" aria-autocomplete="list" role="combobox">
                            <div class="profile-country-menu" role="listbox" hidden></div>
                        </div>
                        <select id="whatsapp_country_iso2" name="whatsapp_country_iso2" class="hidden" aria-hidden="true" tabindex="-1">
                            @foreach($countries as $iso=>$country)<option value="{{ $iso }}" @selected(strtoupper((string)$whatsappCountry) === $iso)>{{ $iso }}</option>@endforeach
                        </select>
                        <input id="whatsapp" name="whatsapp" type="tel" autocomplete="off" data-lpignore="true" data-form-type="other" maxlength="50" value="{{ $nationalNumber(old('whatsapp', $details?->whatsapp), $whatsappCountry) }}" placeholder="WhatsApp number" class="profile-national-number">
                    </div>
                    @error('whatsapp')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="home_contact_country_picker" class="block text-sm font-medium text-slate-700">Home contact</label>
                    <div class="profile-phone-row mt-1">
                        <div class="profile-country-control">
                            <input id="home_contact_country_picker" type="text" autocomplete="new-password" autocapitalize="off" autocorrect="off" spellcheck="false" data-lpignore="true" data-form-type="other" data-country-picker="home_contact_country_iso2" value="{{ $homeContactCountry }} (+{{ $callingCodes[$homeContactCountry] ?? '' }})" placeholder="Country" aria-label="Home contact country and calling code" aria-expanded="false" aria-autocomplete="list" role="combobox">
                            <div class="profile-country-menu" role="listbox" hidden></div>
                        </div>
                        <select id="home_contact_country_iso2" name="home_contact_country_iso2" class="hidden" aria-hidden="true" tabindex="-1">
                            @foreach($countries as $iso=>$country)<option value="{{ $iso }}" @selected(strtoupper((string)$homeContactCountry) === $iso)>{{ $iso }}</option>@endforeach
                        </select>
                        <input id="home_contact" name="home_contact" type="tel" autocomplete="off" data-lpignore="true" data-form-type="other" maxlength="50" value="{{ $nationalNumber(old('home_contact', $details?->home_contact), $homeContactCountry) }}" placeholder="Home contact number" class="profile-national-number">
                    </div>
                    @error('home_contact')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-bold text-slate-900">Profession and company</h2>
            <div class="grid gap-5 md:grid-cols-2">
                <div><label for="profession" class="block text-sm font-medium text-slate-700">Profession</label><input id="profession" name="profession" maxlength="255" value="{{ old('profession', $details?->profession) }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                <div><label for="company" class="block text-sm font-medium text-slate-700">Company</label><input id="company" name="company" maxlength="255" value="{{ old('company', $details?->company) }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                <div class="md:col-span-2"><label for="company_address" class="block text-sm font-medium text-slate-700">Company address</label><textarea id="company_address" name="company_address" rows="3" maxlength="5000" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('company_address', $details?->company_address) }}</textarea></div>
            </div>
        </section>

        <section class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-base font-bold text-slate-900">Addresses</h2><p class="mt-1 text-sm text-slate-500">Add more than one address and choose one primary address.</p></div><button type="button" id="add-address" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Add address</button></div>
            <div id="addresses-list" class="space-y-4">
                @foreach($addresses as $i=>$address)
                    @php
                        // Determine required address types from the persisted record, not old input,
                        // so a failed submission cannot make a mandatory type editable.
                        $persistedAddress = !empty($address['id'])
                            ? $user?->addresses?->firstWhere('id', (int) $address['id'])
                            : null;
                        $storedAddressType = (string) ($persistedAddress?->address_type ?? $address['address_type'] ?? 'home');
                        $normalizedAddressType = strtolower(str_replace([' ', '-'], '_', trim($storedAddressType)));
                        $isPermanentAddress = in_array($normalizedAddressType, ['permanent', 'permanent_address'], true);
                        $isLocalAddress = in_array($normalizedAddressType, ['local', 'local_address', 'residential', 'residential_address', 'current', 'current_address'], true);
                        $isRequiredAddress = $isPermanentAddress || $isLocalAddress;
                        $fixedAddressType = $isPermanentAddress ? 'permanent' : ($isLocalAddress ? 'local' : $storedAddressType);
                        $fixedAddressLabel = $isPermanentAddress ? 'Permanent' : 'Local';
                    @endphp
                    <div class="address-row rounded-xl border border-slate-200 p-4">
                        @if(!empty($address['id']))<input type="hidden" name="addresses[{{ $i }}][id]" value="{{ $address['id'] }}">@endif
                        <input type="hidden" name="addresses[{{ $i }}][_delete]" value="0" class="delete-flag">
                        <div class="mb-3 flex items-center justify-between"><h3 class="font-semibold text-slate-800">Address <span class="address-number">{{ $loop->iteration }}</span></h3>@if($isRequiredAddress)<span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">Required</span>@else<button type="button" class="remove-row text-sm font-medium text-red-600">Remove</button>@endif</div>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div><label class="block text-sm font-medium text-slate-700">Address type *</label>@if($isRequiredAddress)<input type="hidden" name="addresses[{{ $i }}][address_type]" value="{{ $storedAddressType }}"><div class="mt-1 flex min-h-10 items-center rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700">{{ $fixedAddressLabel }} address <span class="ml-2 text-xs text-slate-500">(cannot be changed)</span></div>@else<select name="addresses[{{ $i }}][address_type]" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">@foreach(['home'=>'Home','local'=>'Local','permanent'=>'Permanent','work'=>'Work','other'=>'Other'] as $v=>$l)<option value="{{ $v }}" @selected(($address['address_type'] ?? 'home') === $v)>{{ $l }}</option>@endforeach</select>@endif</div>
                            <div><label class="block text-sm font-medium text-slate-700">Address line 1 *</label><input name="addresses[{{ $i }}][address_line_1]" required maxlength="255" value="{{ $address['address_line_1'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                            <div><label class="block text-sm font-medium text-slate-700">Address line 2</label><input name="addresses[{{ $i }}][address_line_2]" maxlength="255" value="{{ $address['address_line_2'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                            <div><label class="block text-sm font-medium text-slate-700">Locality</label><input name="addresses[{{ $i }}][locality]" maxlength="255" value="{{ $address['locality'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                            <div><label class="block text-sm font-medium text-slate-700">City</label><input name="addresses[{{ $i }}][city]" maxlength="100" value="{{ $address['city'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                            <div><label class="block text-sm font-medium text-slate-700">State</label><input name="addresses[{{ $i }}][state]" maxlength="100" value="{{ $address['state'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                            <div><label class="block text-sm font-medium text-slate-700">Postal code</label><input name="addresses[{{ $i }}][postal_code]" maxlength="20" value="{{ $address['postal_code'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                            <div><label class="block text-sm font-medium text-slate-700">Country</label><input name="addresses[{{ $i }}][country]" maxlength="100" value="{{ $address['country'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="addresses[{{ $i }}][is_primary]" value="1" @checked(filter_var($address['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN)) class="rounded border-slate-300"> Primary address</label>
                        </div>
                    </div>
                @endforeach
            </div>
            @error('addresses')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
        </section>

        <section class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-base font-bold text-slate-900">Emergency contacts</h2><p class="mt-1 text-sm text-slate-500">Add or update emergency contacts.</p></div><button type="button" id="add-emergency" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Add emergency contact</button></div>
            <div id="emergency-list" class="space-y-4">
                @foreach($emergencyContacts as $i=>$contact)
                    <div class="emergency-row rounded-xl border border-slate-200 p-4">
                        @if(!empty($contact['id']))<input type="hidden" name="emergency_contacts[{{ $i }}][id]" value="{{ $contact['id'] }}">@endif
                        <input type="hidden" name="emergency_contacts[{{ $i }}][_delete]" value="0" class="delete-flag">
                        <div class="mb-3 flex items-center justify-between"><h3 class="font-semibold text-slate-800">Emergency contact <span class="contact-number">{{ $loop->iteration }}</span></h3></div>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div><label class="block text-sm font-medium text-slate-700">Name *</label><input name="emergency_contacts[{{ $i }}][contact_name]" required maxlength="255" value="{{ $contact['contact_name'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                            <div><label class="block text-sm font-medium text-slate-700">Relationship</label><input name="emergency_contacts[{{ $i }}][relationship]" maxlength="100" value="{{ $contact['relationship'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                            <div><label for="emergency_country_picker_{{ $i }}" class="block text-sm font-medium text-slate-700">Phone *</label><div class="profile-phone-row mt-1"><div class="profile-country-control"><input id="emergency_country_picker_{{ $i }}" type="text" autocomplete="new-password" autocapitalize="off" autocorrect="off" spellcheck="false" data-lpignore="true" data-form-type="other" data-country-picker="emergency_country_iso2_{{ $i }}" value="{{ strtoupper((string)($contact['country_iso2'] ?? 'IN')) }} (+{{ $callingCodes[strtoupper((string)($contact['country_iso2'] ?? 'IN'))] ?? '' }})" placeholder="Country" aria-label="Emergency contact country and calling code" aria-expanded="false" aria-autocomplete="list" role="combobox"><div class="profile-country-menu" role="listbox" hidden></div></div><select id="emergency_country_iso2_{{ $i }}" name="emergency_contacts[{{ $i }}][country_iso2]" class="hidden" aria-hidden="true" tabindex="-1" required>@foreach($countries as $iso=>$country)<option value="{{ $iso }}" @selected(strtoupper((string)($contact['country_iso2'] ?? 'IN')) === $iso)>{{ $iso }}</option>@endforeach</select><input name="emergency_contacts[{{ $i }}][phone]" type="tel" required maxlength="50" value="{{ $nationalNumber($contact['phone'] ?? '', $contact['country_iso2'] ?? 'IN') }}" placeholder="Phone number" class="profile-national-number"></div></div>
                            <div><label class="block text-sm font-medium text-slate-700">Extension</label><input name="emergency_contacts[{{ $i }}][extension]" maxlength="20" value="{{ $contact['extension'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                            <div><label class="block text-sm font-medium text-slate-700">Notes</label><input name="emergency_contacts[{{ $i }}][notes]" maxlength="2000" value="{{ $contact['notes'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
                            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="emergency_contacts[{{ $i }}][is_primary]" value="1" @checked(filter_var($contact['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN)) class="rounded border-slate-300"> Primary emergency contact</label>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="flex flex-wrap justify-end gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <a href="{{ route('member.profile', $memberRecord->id) }}" class="inline-flex items-center rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</a>
            <button type="submit" class="inline-flex items-center rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Save changes</button>
        </div>
    </form>
</div>
<script>
(() => {
    // Compact country/calling-code combobox: one canonical option per ISO country.
    const profileCountries = @json($countries);
    const normalize = (value) => String(value ?? '').trim().toLocaleLowerCase();
    const initCountryPicker = (input) => {
        const select = document.getElementById(input.dataset.countryPicker);
        const menu = input.parentElement.querySelector('.profile-country-menu');
        if (!select || !menu) return;
        const regionNames = typeof Intl !== 'undefined' && Intl.DisplayNames
            ? new Intl.DisplayNames(['en'], { type: 'region' })
            : null;
        const countries = Object.entries(profileCountries).map(([iso, country]) => {
            const countryCode = String(iso).toUpperCase();
            const suppliedName = typeof country === 'string' ? country : (country?.name ?? country?.label ?? '');
            let fullName = suppliedName;
            // Some country datasets provide the ISO code as the name. Resolve it to a readable name.
            if (!fullName || fullName.toUpperCase() === countryCode) {
                try { fullName = regionNames?.of(countryCode) || countryCode; }
                catch (_) { fullName = countryCode; }
            }
            const callingCode = typeof country === 'object' && country !== null
                ? (country.calling_code ?? country.callingCode ?? country.dial_code ?? '')
                : '';
            return {
                iso: countryCode,
                name: fullName,
                code: String(callingCode),
                label: `${countryCode} (+${callingCode})`,
            };
        }).sort((a, b) => a.name.localeCompare(b.name));
        let activeIndex = -1;
        const selectedCountry = () => countries.find(country => country.iso === select.value) || countries[0];
        const displaySelected = () => {
            const country = selectedCountry();
            input.value = country ? country.label : '';
            input.setCustomValidity('');
            input.setAttribute('aria-expanded', 'false');
            menu.hidden = true;
            activeIndex = -1;
        };
        const choose = (country) => {
            if (!country) return;
            select.value = country.iso;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            displaySelected();
        };
        const render = (query = '') => {
            const q = normalize(query).replace(/^\+/, '');
            const matches = countries.filter(country => !q ||
                normalize(country.name).includes(q) || normalize(country.iso).includes(q) ||
                country.code.includes(q) || (`${country.iso} ${country.code}`).includes(q));
            menu.replaceChildren();
            matches.slice(0, 80).forEach((country, index) => {
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'profile-country-option';
                option.role = 'option';
                option.setAttribute('aria-selected', country.iso === select.value ? 'true' : 'false');
                const name = document.createElement('span');
                name.textContent = country.name;
                const code = document.createElement('span');
                code.className = 'shrink-0 font-medium text-slate-600';
                code.textContent = `+${country.code}`;
                option.append(name, code);
                option.addEventListener('mousedown', event => event.preventDefault());
                option.addEventListener('click', () => choose(country));
                menu.append(option);
            });
            if (!matches.length) {
                const empty = document.createElement('div');
                empty.className = 'px-3 py-2 text-sm text-slate-500';
                empty.textContent = 'No matching country';
                menu.append(empty);
            }
            menu.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            activeIndex = -1;
        };
        input.addEventListener('focus', () => {
            input.value = '';
            render('');
        });
        input.addEventListener('input', () => render(input.value));
        input.addEventListener('keydown', event => {
            const options = [...menu.querySelectorAll('[role="option"]')];
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (menu.hidden) render(input.value);
                const current = [...menu.querySelectorAll('[role="option"]')];
                activeIndex = Math.max(0, Math.min(current.length - 1, activeIndex + (event.key === 'ArrowDown' ? 1 : -1)));
                current.forEach((option, index) => option.setAttribute('aria-selected', index === activeIndex ? 'true' : 'false'));
                current[activeIndex]?.scrollIntoView({ block: 'nearest' });
            } else if (event.key === 'Enter' && !menu.hidden) {
                event.preventDefault();
                const current = [...menu.querySelectorAll('[role="option"]')];
                if (activeIndex >= 0) current[activeIndex]?.click();
                else if (current.length === 1) current[0].click();
            } else if (event.key === 'Escape') {
                displaySelected();
                input.blur();
            }
        });
        input.addEventListener('blur', () => {
            window.setTimeout(() => {
                if (!menu.contains(document.activeElement)) displaySelected();
            }, 120);
        });
        displaySelected();
    };
    document.querySelectorAll('[data-country-picker]').forEach(initCountryPicker);

    const addressList = document.getElementById('addresses-list');
    const emergencyList = document.getElementById('emergency-list');
    const countryOptions = @json($countries);
    const callingCodes = @json($callingCodes);
    const renumber = (list, rowSelector, prefix, numberClass) => {
        [...list.querySelectorAll(rowSelector)].forEach((row, index) => {
            row.querySelector(`.${numberClass}`).textContent = index + 1;
        });
    };
    const markRemove = (row) => {
        const flag = row.querySelector('.delete-flag');
        if (flag) {
            flag.value = '1';
            row.querySelectorAll('input,select,textarea').forEach((field) => {
                if (field !== flag && field.type !== 'hidden') field.disabled = true;
            });
            row.classList.add('hidden');
        } else {
            row.remove();
        }
    };
    document.querySelectorAll('.remove-row').forEach(button => button.addEventListener('click', () => markRemove(button.closest('.address-row, .emergency-row'))));
    document.getElementById('add-address').addEventListener('click', () => {
        const index = Math.max(-1, ...[...addressList.querySelectorAll('[name^="addresses["]')].map(el => Number((el.name.match(/^addresses\[(\d+)\]/)||[])[1] ?? -1))) + 1;
        const row = document.createElement('div');
        row.className = 'address-row rounded-xl border border-slate-200 p-4';
        row.innerHTML = `<input type="hidden" name="addresses[${index}][_delete]" value="0" class="delete-flag"><div class="mb-3 flex items-center justify-between"><h3 class="font-semibold">Address <span class="address-number"></span></h3><button type="button" class="remove-row text-sm font-medium text-red-600">Remove</button></div><div class="grid gap-4 md:grid-cols-2"><div><label class="block text-sm font-medium">Address type *</label><select name="addresses[${index}][address_type]" required class="mt-1 block w-full rounded-lg border px-3 py-2 text-sm"><option value="home">Home</option><option value="local">Local</option><option value="permanent">Permanent</option><option value="work">Work</option><option value="other">Other</option></select></div>${[['address_line_1','Address line 1 *',255],['address_line_2','Address line 2',255],['locality','Locality',255],['city','City',100],['state','State',100],['postal_code','Postal code',20],['country','Country',100]].map(([name,label,max])=>`<div><label class="block text-sm font-medium">${label}</label><input name="addresses[${index}][${name}]" maxlength="${max}" ${name==='address_line_1'?'required':''} class="mt-1 block w-full rounded-lg border px-3 py-2 text-sm"></div>`).join('')}<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="addresses[${index}][is_primary]" value="1"> Primary address</label></div>`;
        row.querySelector('.remove-row').addEventListener('click', () => markRemove(row));
        addressList.appendChild(row); renumber(addressList,'.address-row','addresses','address-number');
    });
    document.getElementById('add-emergency').addEventListener('click', () => {
        const index = Math.max(-1, ...[...emergencyList.querySelectorAll('[name^="emergency_contacts["]')].map(el => Number((el.name.match(/^emergency_contacts\\[(\\d+)\\]/)||[])[1] ?? -1))) + 1;
        const options = Object.entries(countryOptions).map(([iso]) => `<option value="${iso}" ${iso.toUpperCase()==='IN'?'selected':''}>${iso.toUpperCase()}</option>`).join('');
        const defaultCode = callingCodes.IN ?? '';
        const row = document.createElement('div'); row.className='emergency-row rounded-xl border border-slate-200 p-4';
        row.innerHTML = `<input type="hidden" name="emergency_contacts[${index}][_delete]" value="0" class="delete-flag"><div class="mb-3 flex items-center justify-between"><h3 class="font-semibold">Emergency contact <span class="contact-number"></span></h3></div><div class="grid gap-4 md:grid-cols-2"><div><label class="block text-sm font-medium">Name *</label><input name="emergency_contacts[${index}][contact_name]" required maxlength="255" class="mt-1 block w-full rounded-lg border px-3 py-2 text-sm"></div><div><label class="block text-sm font-medium">Relationship</label><input name="emergency_contacts[${index}][relationship]" maxlength="100" class="mt-1 block w-full rounded-lg border px-3 py-2 text-sm"></div><div><label for="emergency_country_picker_${index}" class="block text-sm font-medium">Phone *</label><div class="profile-phone-row mt-1"><div class="profile-country-control"><input id="emergency_country_picker_${index}" type="text" autocomplete="new-password" autocapitalize="off" autocorrect="off" spellcheck="false" data-lpignore="true" data-form-type="other" data-country-picker="emergency_country_iso2_${index}" value="IN (+${defaultCode})" placeholder="Country" aria-label="Emergency contact country and calling code" aria-expanded="false" aria-autocomplete="list" role="combobox"><div class="profile-country-menu" role="listbox" hidden></div></div><select id="emergency_country_iso2_${index}" name="emergency_contacts[${index}][country_iso2]" class="hidden" aria-hidden="true" tabindex="-1" required>${options}</select><input name="emergency_contacts[${index}][phone]" type="tel" required maxlength="50" placeholder="Phone number" class="profile-national-number"></div></div><div><label class="block text-sm font-medium">Extension</label><input name="emergency_contacts[${index}][extension]" maxlength="20" class="mt-1 block w-full rounded-lg border px-3 py-2 text-sm"></div><div><label class="block text-sm font-medium">Notes</label><input name="emergency_contacts[${index}][notes]" maxlength="2000" class="mt-1 block w-full rounded-lg border px-3 py-2 text-sm"></div><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="emergency_contacts[${index}][is_primary]" value="1"> Primary emergency contact</label></div>`;
        emergencyList.appendChild(row);
        initCountryPicker(row.querySelector('[data-country-picker]'));
        renumber(emergencyList,'.emergency-row','emergency_contacts','contact-number');
    });
})();
</script>
@endcomponent
