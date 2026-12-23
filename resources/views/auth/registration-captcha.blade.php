<div class="mb-6">
    @if ($captchaReady)
        <div class="scale-[0.92] lg:scale-100 origin-left">
            {!! NoCaptcha::renderJs() !!}
            {!! NoCaptcha::display() !!}
        </div>
        @error('g-recaptcha-response')
            <p role="alert" class="text-red-500 text-sm mt-2">{{ $message }}</p>
        @enderror
    @else
        <p role="alert" class="text-red-500 text-sm mt-2">
            {{ \App\Rules\RegistrationCaptcha::UNAVAILABLE }}
        </p>
    @endif
</div>
