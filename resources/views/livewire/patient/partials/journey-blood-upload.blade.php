{{--
    Blood-test upload for the "blood tests in the past 12 months" question. Optional. Files wait in private storage
    until the patient's account exists, then move onto their health file (only they and their treating doctor can open them).
--}}
<div class="zbloodup" wire:key="blood-upload">
    <label for="bloodUploads"><b>Add your results</b> <span>(optional)</span></label>
    <p class="zbloodup-note">PDF, JPG or PNG, up to 10 MB each, up to 5 files. Only you and your doctor can see them.</p>
    <input id="bloodUploads" type="file" wire:model="bloodUploads" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" multiple>
    <div wire:loading wire:target="bloodUploads" class="zbloodup-note">Uploading...</div>
    @error('bloodUploads') <p class="zbloodup-error" role="alert">{{ $message }}</p> @enderror
    @if(! empty($bloodFileNames))
        <ul class="zbloodup-list">
            @foreach($bloodFileNames as $i => $name)
                <li wire:key="bf-{{ $i }}"><span>{{ $name }}</span><button type="button" class="zcare-link" wire:click="removeBloodFile({{ $i }})">Remove</button></li>
            @endforeach
        </ul>
    @endif
</div>