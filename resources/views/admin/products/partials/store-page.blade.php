{{-- Online Store Page: product page sections and pack offers (App\Support\ProductStorePage). $product is null on create. --}}
@php
    $sp = $product ?? null;
    $faqRows = old('faqs', $sp?->faqs ?? []);
    $packRows = old('pack_offers', $sp?->pack_offers ?? []);
    $fieldClass = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
@endphp
<div class="md:col-span-2 border-t border-gray-200 pt-4"
     x-data="{ open: {{ ($sp && ($sp->benefits || $sp->ingredients || $sp->faqs || $sp->pack_offers)) || $errors->hasAny(['benefits','ingredients','how_to_use','precautions','urdu_description','faqs.*','pack_offers.*']) ? 'true' : 'false' }},
               faqs: @js(array_values($faqRows)), packs: @js(array_values($packRows)) }">
    <button type="button" @click="open = !open" class="flex w-full items-center justify-between text-left">
        <span>
            <span class="font-medium text-gray-800"><i class="fas fa-store text-purple-600 mr-1"></i> Online Store Page</span>
            <span class="block text-xs text-gray-500">Sections shown on the website's product page, and pack offers. Every blank section is hidden.</span>
        </span>
        <i class="fas" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
    </button>

    <div x-show="open" x-cloak class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Benefits <span class="text-xs text-gray-400">(one per line)</span></label>
            <textarea name="benefits" rows="4" class="{{ $fieldClass }}" placeholder="Reduces hair fall&#10;Strengthens roots">{{ old('benefits', $sp?->benefits) }}</textarea>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Ingredients</label>
            <textarea name="ingredients" rows="4" class="{{ $fieldClass }}" placeholder="Amla, Bhringraj, Coconut oil...">{{ old('ingredients', $sp?->ingredients) }}</textarea>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">How to use</label>
            <textarea name="how_to_use" rows="4" class="{{ $fieldClass }}">{{ old('how_to_use', $sp?->how_to_use) }}</textarea>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Precautions</label>
            <textarea name="precautions" rows="4" class="{{ $fieldClass }}" placeholder="Patch test first. Ask a doctor if pregnant...">{{ old('precautions', $sp?->precautions) }}</textarea>
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">Urdu description <span class="text-xs text-gray-400">(shown right-to-left)</span></label>
            <textarea name="urdu_description" rows="4" dir="rtl" class="{{ $fieldClass }}">{{ old('urdu_description', $sp?->urdu_description) }}</textarea>
        </div>

        {{-- FAQs --}}
        <div class="md:col-span-2">
            <label class="block text-sm font-medium text-gray-700 mb-1">FAQs</label>
            <template x-for="(f, i) in faqs" :key="i">
                <div class="mb-2 grid grid-cols-1 md:grid-cols-[1fr_2fr_auto] gap-2">
                    <input type="text" :name="`faqs[${i}][q]`" x-model="f.q" maxlength="300" placeholder="Question" class="{{ $fieldClass }}">
                    <textarea :name="`faqs[${i}][a]`" x-model="f.a" rows="1" maxlength="2000" placeholder="Answer" class="{{ $fieldClass }}"></textarea>
                    <button type="button" @click="faqs.splice(i, 1)" class="px-3 text-red-600 hover:text-red-800" title="Remove"><i class="fas fa-times"></i></button>
                </div>
            </template>
            <button type="button" @click="faqs.push({q: '', a: ''})" x-show="faqs.length < 20" class="text-sm text-blue-600 hover:underline"><i class="fas fa-plus mr-1"></i> Add question</button>
            @error('faqs.*')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>

        {{-- Pack offers --}}
        <div class="md:col-span-2" x-show="!hasVariants">
            <label class="block text-sm font-medium text-gray-700 mb-1">
                Pack offers
                <x-help-tooltip>Price for buying several together, e.g. 3 bottles (3-month course) for 3900. Shoppers pick a pack on the product page; any cart quantity at or above a pack's size gets that pack's per-unit price. Must be cheaper per unit than the Sale Price.</x-help-tooltip>
            </label>
            <template x-for="(p, i) in packs" :key="i">
                <div class="mb-2 grid grid-cols-[90px_140px_1fr_auto] gap-2">
                    <input type="number" :name="`pack_offers[${i}][qty]`" x-model="p.qty" min="2" max="100" placeholder="Qty" class="{{ $fieldClass }}">
                    <input type="number" :name="`pack_offers[${i}][price]`" x-model="p.price" min="1" step="0.01" placeholder="Pack price" class="{{ $fieldClass }}">
                    <input type="text" :name="`pack_offers[${i}][label]`" x-model="p.label" maxlength="80" placeholder="Label, e.g. 3-month course (most popular)" class="{{ $fieldClass }}">
                    <button type="button" @click="packs.splice(i, 1)" class="px-3 text-red-600 hover:text-red-800" title="Remove"><i class="fas fa-times"></i></button>
                </div>
            </template>
            <button type="button" @click="packs.push({qty: '', price: '', label: ''})" x-show="packs.length < 6" class="text-sm text-blue-600 hover:underline"><i class="fas fa-plus mr-1"></i> Add pack</button>
            @error('pack_offers.*')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
    </div>
</div>
