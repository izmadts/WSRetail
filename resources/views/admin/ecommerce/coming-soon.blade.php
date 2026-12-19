@extends('layouts.admin')

@section('title', 'Ecommerce Settings - Coming Soon')
@section('page-title', 'Ecommerce Settings')

@section('content')
@include('admin.settings.partials.tabs')
@include('admin.ecommerce.partials.tabs')
@include('admin.ecommerce.partials.flash')

@php
    $on = old('coming_soon_enabled', $settings['coming_soon_enabled']) == '1';
    $media = [
        'coming_soon_video_desktop' => ['Desktop video (16:9)', 'MP4 or WebM, up to 30 MB. Plays silently on a loop behind the text on computers.', 'video'],
        'coming_soon_video_mobile' => ['Mobile video (9:16)', 'MP4 or WebM, up to 30 MB. Used on phones. Leave empty to use the desktop video.', 'video'],
        'coming_soon_image' => ['Background image', 'JPG, PNG or WebP, up to 4 MB. Shown when there is no video, and while a video loads.', 'image'],
    ];
@endphp

<form action="{{ route('admin.settings.ecommerce.coming-soon.update') }}" method="POST" enctype="multipart/form-data" class="space-y-6 max-w-3xl">
    @csrf

    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-hourglass-half text-purple-600 mr-2"></i> Coming Soon Mode</h4>
            <p class="mt-1 text-sm text-gray-500">
                While this is on, every storefront page shows one launch page instead of the shop. Your team can still open the full shop
                with the preview link below, so you can add products and test checkout before you open.
            </p>
        </div>
        <div class="p-6 space-y-5">
            <div class="flex items-start gap-3 p-4 rounded-lg {{ $on ? 'bg-amber-50 border border-amber-200' : 'bg-gray-50 border border-gray-200' }}">
                <input type="hidden" name="coming_soon_enabled" value="0">
                <label class="inline-flex items-start gap-3 cursor-pointer">
                    <input type="checkbox" name="coming_soon_enabled" value="1" {{ $on ? 'checked' : '' }}
                        class="mt-0.5 w-5 h-5 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                    <span>
                        <span class="block text-sm font-semibold text-gray-900">Show the coming soon page on the storefront</span>
                        <span class="block text-xs text-gray-500 mt-0.5">
                            Status now: <strong class="{{ $settings['coming_soon_enabled'] === '1' ? 'text-amber-700' : 'text-green-700' }}">{{ $settings['coming_soon_enabled'] === '1' ? 'Coming soon page is live' : 'Store is open' }}</strong>.
                            Turn this off on launch day; the shop appears within a minute.
                        </span>
                    </span>
                </label>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Heading</label>
                <input type="text" name="coming_soon_title" value="{{ old('coming_soon_title', $settings['coming_soon_title']) }}" maxlength="120" required
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Message</label>
                <textarea name="coming_soon_message" rows="3" maxlength="500"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">{{ old('coming_soon_message', $settings['coming_soon_message']) }}</textarea>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Second line (optional)</label>
                <input type="text" name="coming_soon_secondary_text" value="{{ old('coming_soon_secondary_text', $settings['coming_soon_secondary_text']) }}" maxlength="200" dir="auto"
                    placeholder="e.g. an Urdu line, or 'Handmade in Multan'"
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Launch date and time (optional)</label>
                    <input type="datetime-local" name="coming_soon_launch_at"
                        value="{{ old('coming_soon_launch_at', $settings['coming_soon_launch_at'] ? \Illuminate\Support\Carbon::parse($settings['coming_soon_launch_at'])->format('Y-m-d\TH:i') : '') }}"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-purple-500">
                    <p class="mt-1 text-xs text-gray-500">Shows a countdown. It does not open the store by itself: turn the switch off on the day.</p>
                </div>
                <div class="flex items-end">
                    <div>
                        <input type="hidden" name="coming_soon_signups_enabled" value="0">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="coming_soon_signups_enabled" value="1"
                                {{ old('coming_soon_signups_enabled', $settings['coming_soon_signups_enabled']) == '1' ? 'checked' : '' }}
                                class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500">
                            <span class="text-sm font-medium text-gray-700">Ask visitors for their WhatsApp number</span>
                        </label>
                        <p class="mt-1 text-xs text-gray-500">Numbers are listed below, so you can message them on launch day.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-card overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-film text-purple-600 mr-2"></i> Background</h4>
            <p class="mt-1 text-sm text-gray-500">Optional. Without any of these, the page uses your Appearance colours.</p>
        </div>
        <div class="p-6 space-y-5">
            @foreach ($media as $key => [$label, $help, $kind])
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">{{ $label }}</label>
                    @if ($settings[$key])
                        <div class="mb-2 flex items-center gap-3">
                            @if ($kind === 'video')
                                <video src="{{ asset($settings[$key]) }}" class="h-24 rounded border border-gray-200" muted loop autoplay playsinline></video>
                            @else
                                <img src="{{ asset($settings[$key]) }}" alt="" class="h-24 rounded border border-gray-200">
                            @endif
                            <label class="inline-flex items-center gap-1 text-xs text-red-600 cursor-pointer">
                                <input type="checkbox" name="remove_{{ $key }}" value="1" class="rounded border-gray-300"> Remove
                            </label>
                        </div>
                    @endif
                    <input type="file" name="{{ $key }}" accept="{{ $kind === 'video' ? 'video/mp4,video/webm' : 'image/jpeg,image/png,image/webp' }}"
                        class="block w-full text-sm text-gray-600 file:mr-3 file:px-3 file:py-1 file:rounded-lg file:border-0 file:bg-gray-900 file:text-white file:text-xs file:cursor-pointer">
                    <p class="mt-1 text-xs text-gray-500">{{ $help }}</p>
                </div>
            @endforeach
        </div>
    </div>

    <button type="submit" class="px-4 py-2 bg-purple-600 text-white rounded-lg font-medium hover:bg-purple-700 transition-colors duration-200">
        <i class="fas fa-save mr-1"></i> Save
    </button>
</form>

<div class="mt-6 bg-white rounded-xl shadow-card overflow-hidden max-w-3xl">
    <div class="px-6 py-4 border-b border-gray-200">
        <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-eye text-purple-600 mr-2"></i> Preview link (team only)</h4>
        <p class="mt-1 text-sm text-gray-500">Opening this link once shows the full shop on that browser for 30 days, even while coming soon is on. Don't post it publicly.</p>
    </div>
    <div class="p-6 space-y-3">
        @if ($previewUrl)
            <div class="flex gap-2">
                <input type="text" readonly value="{{ $previewUrl }}" id="cs-preview-url" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm bg-gray-50 font-mono">
                <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('cs-preview-url').value); this.innerText='Copied'"
                    class="px-3 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200">Copy</button>
            </div>
            <p class="text-xs text-gray-500">To leave preview on a browser, open <span class="font-mono">{{ rtrim(\App\Models\Setting::get('storefront_url', ''), '/') }}/?preview=off</span>.</p>
        @else
            <p class="text-sm text-amber-700">Set the Storefront URL in the <a href="{{ route('admin.settings.ecommerce.store') }}" class="underline">Store</a> tab to get the preview link.</p>
        @endif
        <form action="{{ route('admin.settings.ecommerce.coming-soon.preview-key') }}" method="POST" onsubmit="return confirm('Make a new preview link? The old one will stop working.')">
            @csrf
            <button type="submit" class="text-sm text-purple-600 hover:underline"><i class="fas fa-sync-alt mr-1"></i> Make a new preview link</button>
        </form>
    </div>
</div>

<div class="mt-6 bg-white rounded-xl shadow-card overflow-hidden max-w-3xl">
    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
        <div>
            <h4 class="text-lg font-semibold text-gray-900"><i class="fas fa-users text-purple-600 mr-2"></i> Waiting list</h4>
            <p class="mt-1 text-sm text-gray-500">{{ $signups->total() }} {{ \Illuminate\Support\Str::plural('person', $signups->total()) }} asked to hear when you open.</p>
        </div>
        @if ($signups->total())
            <a href="{{ route('admin.settings.ecommerce.coming-soon.signups.export') }}" class="px-3 py-2 bg-gray-100 rounded-lg text-sm hover:bg-gray-200"><i class="fas fa-download mr-1"></i> Download CSV</a>
        @endif
    </div>
    @if ($signups->count())
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-gray-600 text-left">
                <tr><th class="px-6 py-2">Name</th><th class="px-6 py-2">Phone</th><th class="px-6 py-2">City</th><th class="px-6 py-2">Date</th><th class="px-6 py-2"></th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($signups as $signup)
                    <tr>
                        <td class="px-6 py-2">{{ $signup->name ?: '-' }}</td>
                        <td class="px-6 py-2 font-mono">{{ $signup->phone }}</td>
                        <td class="px-6 py-2">{{ $signup->city ?: '-' }}</td>
                        <td class="px-6 py-2 text-gray-500">{{ $signup->created_at?->format('d M Y, H:i') }}</td>
                        <td class="px-6 py-2 text-right">
                            <form action="{{ route('admin.settings.ecommerce.coming-soon.signups.destroy', $signup) }}" method="POST" onsubmit="return confirm('Remove this number?')">
                                @csrf @method('DELETE')
                                <button class="text-red-600 hover:underline text-xs">Remove</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="px-6 py-3">{{ $signups->links() }}</div>
    @else
        <p class="px-6 py-4 text-sm text-gray-500">No one yet.</p>
    @endif
</div>
@endsection
