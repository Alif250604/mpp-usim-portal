{{-- Poster, message and WhatsApp group link (create form and VOL-05 page). --}}
<div class="mb-3">
    <label for="poster" class="form-label">{{ ($hasPoster ?? false) ? 'Replace poster' : 'Poster image' }} <span class="text-secondary fw-normal">(optional)</span></label>
    <input type="file" id="poster" name="poster" accept="image/jpeg,image/png,image/webp" aria-describedby="poster-help"
           class="form-control @error('poster') is-invalid @enderror">
    <div id="poster-help" class="form-text">JPG, PNG or WebP, up to 5 MB. Shown to students on the program page.</div>
    @error('poster') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="mb-3">
    <label for="registered_message" class="form-label">Message for registered volunteers <span class="text-secondary fw-normal">(optional)</span></label>
    <textarea id="registered_message" name="registered_message" rows="3" maxlength="2000" aria-describedby="registered-message-help"
              class="form-control @error('registered_message') is-invalid @enderror">{{ old('registered_message', $program?->registered_message) }}</textarea>
    <div id="registered-message-help" class="form-text">Only students who have registered see this, for example a briefing time or what to bring.</div>
    @error('registered_message') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>

<div class="mb-3">
    <label for="group_link" class="form-label">WhatsApp group link <span class="text-secondary fw-normal">(optional)</span></label>
    <input type="url" id="group_link" name="group_link" maxlength="255" placeholder="https://chat.whatsapp.com/…" aria-describedby="group-link-help"
           value="{{ old('group_link', $program?->group_link) }}"
           class="form-control @error('group_link') is-invalid @enderror">
    <div id="group-link-help" class="form-text">Only registered volunteers see the "Join the WhatsApp group" button.</div>
    @error('group_link') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
