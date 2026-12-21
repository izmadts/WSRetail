<div class="mb-6 border-b border-gray-200">
    <nav class="flex flex-wrap gap-1 -mb-px">
        <a href="{{ route('admin.settings.ecommerce.store') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 transition-colors duration-150 {{ request()->routeIs('admin.settings.ecommerce.store*') ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas fa-store mr-1"></i> Store
        </a>
        <a href="{{ route('admin.settings.ecommerce.coming-soon') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 transition-colors duration-150 {{ request()->routeIs('admin.settings.ecommerce.coming-soon*') ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas fa-hourglass-half mr-1"></i> Coming Soon @if(\App\Support\ComingSoon::enabled())<span class="ml-1 inline-block px-1.5 py-0.5 rounded text-xs font-semibold bg-amber-100 text-amber-700">ON</span>@endif
        </a>
        <a href="{{ route('admin.settings.ecommerce.payment') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 transition-colors duration-150 {{ request()->routeIs('admin.settings.ecommerce.payment*') ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas fa-credit-card mr-1"></i> Payment
        </a>
        <a href="{{ route('admin.settings.ecommerce.orders') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 transition-colors duration-150 {{ request()->routeIs('admin.settings.ecommerce.orders*') ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas fa-clipboard-check mr-1"></i> Orders @unless(\App\Support\Modules::enabled('order_desk'))<i class="fas fa-lock text-xs ml-1 text-gray-400" title="Not in your license"></i>@endunless
        </a>
        <a href="{{ route('admin.settings.ecommerce.offers') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 transition-colors duration-150 {{ request()->routeIs('admin.settings.ecommerce.offers*') ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas fa-tags mr-1"></i> Offers @unless(\App\Support\Modules::enabled('offers'))<i class="fas fa-lock text-xs ml-1 text-gray-400" title="Not in your license"></i>@endunless
        </a>
        <a href="{{ route('admin.settings.ecommerce.reviews') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 transition-colors duration-150 {{ request()->routeIs('admin.settings.ecommerce.reviews*') ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas fa-star mr-1"></i> Reviews @unless(\App\Support\Modules::enabled('reviews'))<i class="fas fa-lock text-xs ml-1 text-gray-400" title="Not in your license"></i>@endunless
        </a>
        <a href="{{ route('admin.settings.ecommerce.landing-pages') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 transition-colors duration-150 {{ request()->routeIs('admin.settings.ecommerce.landing-pages*') ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas fa-bullseye mr-1"></i> Landing Pages @unless(\App\Support\Modules::enabled('landing_pages'))<i class="fas fa-lock text-xs ml-1 text-gray-400" title="Not in your license"></i>@endunless
        </a>
        <a href="{{ route('admin.settings.ecommerce.shipping') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 transition-colors duration-150 {{ request()->routeIs('admin.settings.ecommerce.shipping*') ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas fa-truck mr-1"></i> Shipping
        </a>
        <a href="{{ route('admin.settings.ecommerce.policies') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 transition-colors duration-150 {{ request()->routeIs('admin.settings.ecommerce.policies*') ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas fa-file-contract mr-1"></i> Policies
        </a>
        <a href="{{ route('admin.settings.ecommerce.appearance') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 transition-colors duration-150 {{ request()->routeIs('admin.settings.ecommerce.appearance*') ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas fa-paint-brush mr-1"></i> Appearance
        </a>
        <a href="{{ route('admin.settings.ecommerce.marketing') }}"
            class="px-4 py-2.5 text-sm font-medium border-b-2 transition-colors duration-150 {{ request()->routeIs('admin.settings.ecommerce.marketing*') ? 'border-purple-600 text-purple-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
            <i class="fas fa-bullhorn mr-1"></i> Marketing @unless(\App\Support\Modules::enabled('marketing'))<i class="fas fa-lock text-xs ml-1 text-gray-400" title="Not in your license"></i>@endunless
        </a>
    </nav>
</div>
