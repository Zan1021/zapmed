@extends('layouts.patient')

@section('content')
@php
    $brand = config('spar.branding.name', 'SPAR Pharmacy');
    $email = config('spar.privacy.contact_email', 'privacy@zapmed.co.za');
    $operator = config('spar.privacy.operator', 'Contro SACO (Pty) Ltd t/a Zapmed');
    $updated = config('spar.privacy.updated', '9 December 2026');
@endphp
<div class="max-w-2xl mx-auto bg-white rounded-2xl shadow-sm border border-gray-100 p-6 my-6 text-sm text-gray-700 leading-relaxed">
    <h1 class="text-2xl font-bold text-gray-900 mb-1">Privacy policy</h1>
    <p class="text-xs text-gray-500 mb-6">{{ $brand }} medication tracker · Last updated {{ $updated }}</p>

    <p class="mb-4">
        This policy explains how the {{ $brand }} medication tracker (this website, its WhatsApp and text messages)
        handles your personal information, in line with the Protection of Personal Information Act (POPIA).
    </p>

    <h2 class="text-base font-semibold text-gray-900 mt-6 mb-2">1. Who is responsible</h2>
    <p class="mb-2">Your SPAR pharmacy is responsible for your information. {{ $operator }} runs this system for the pharmacy and only uses your information on the pharmacy's instructions.</p>

    <h2 class="text-base font-semibold text-gray-900 mt-6 mb-2">2. What we hold</h2>
    <ul class="list-disc pl-5 space-y-1 mb-2">
        <li>Your name, cell number, email address (if you give it) and date of birth.</li>
        <li>Your pharmacy profile code and the names of dependants on your profile.</li>
        <li>Your chronic medication, repeats and collection history, as kept by your pharmacy.</li>
        <li>Orders you place, messages you send to the pharmacy, and your consent choices.</li>
        <li>Basic technical records (for example when a link was opened) to keep the service secure.</li>
    </ul>

    <h2 class="text-base font-semibold text-gray-900 mt-6 mb-2">3. Why we use it</h2>
    <ul class="list-disc pl-5 space-y-1 mb-2">
        <li>To show you your medication and repeats.</li>
        <li>To remind you when medication is due or a script must be renewed.</li>
        <li>To let you order ahead and chat to your pharmacy.</li>
        <li>To send you a one-time code so only you can open your information.</li>
    </ul>
    <p class="mb-2">We only do this with your consent, which you give on your phone before you see any medication details. We do not sell your information and do not use it for advertising by others.</p>

    <h2 class="text-base font-semibold text-gray-900 mt-6 mb-2">4. Who can see it</h2>
    <ul class="list-disc pl-5 space-y-1 mb-2">
        <li>Staff at your SPAR pharmacy.</li>
        <li>{{ $operator }}, which runs and supports the system.</li>
        <li>WhatsApp (Meta) and our text message provider, only to deliver messages to you. Messages contain your first name and the pharmacy name, never your medication.</li>
    </ul>

    <h2 class="text-base font-semibold text-gray-900 mt-6 mb-2">5. How we protect it</h2>
    <p class="mb-2">The website uses an encrypted connection. Your cell number, email, date of birth and profile code are stored encrypted. Staff only see members of their own pharmacy, and access is logged. Links sent to you are private, expire, and need a one-time code.</p>

    <h2 class="text-base font-semibold text-gray-900 mt-6 mb-2">6. How long we keep it</h2>
    <p class="mb-2">We keep your information while you use the tracker. Your pharmacy may have to keep dispensing records for longer by law; those stay with the pharmacy.</p>

    <h2 class="text-base font-semibold text-gray-900 mt-6 mb-2">7. Your choices and rights</h2>
    <ul class="list-disc pl-5 space-y-1 mb-2">
        <li><strong>Stop messages:</strong> reply STOP on WhatsApp, or tap "No thanks" on the consent screen.</li>
        <li><strong>See or correct your information:</strong> ask at your pharmacy or email {{ $email }}.</li>
        <li><strong>Withdraw consent</strong> at any time. This stops all reminders.</li>
    </ul>

    <h2 id="delete" class="text-base font-semibold text-gray-900 mt-6 mb-2">8. Deleting your information</h2>
    <p class="mb-2">To have your tracker information deleted:</p>
    <ol class="list-decimal pl-5 space-y-1 mb-2">
        <li>Ask at your SPAR pharmacy counter, or</li>
        <li>Email <a class="text-green-700 underline" href="mailto:{{ $email }}?subject=Delete%20my%20SPAR%20tracker%20information">{{ $email }}</a> with the subject "Delete my SPAR tracker information" and the cell number you used.</li>
    </ol>
    <p class="mb-2">We will confirm it is you, then delete your tracker information within 30 days and let you know. Records your pharmacy must keep by law are not affected.</p>

    <h2 class="text-base font-semibold text-gray-900 mt-6 mb-2">9. Questions and complaints</h2>
    <p class="mb-2">Email {{ $email }}. You may also complain to the Information Regulator: <a class="text-green-700 underline" href="https://inforegulator.org.za" rel="noopener">inforegulator.org.za</a>.</p>
</div>
@endsection
