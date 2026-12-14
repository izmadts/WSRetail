<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LandingPage;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Settings > Ecommerce > Landing Pages: ad pages served at {store}/lp/{slug}. */
class LandingPageController extends Controller
{
    public function index()
    {
        $pages = LandingPage::with('product:id,name')->latest()->get();
        $storeUrl = rtrim((string) Setting::get('storefront_url', ''), '/');

        return view('admin.ecommerce.landing-pages.index', compact('pages', 'storeUrl'));
    }

    public function create()
    {
        return $this->form(new LandingPage(['is_active' => true, 'show_reviews' => true, 'show_faqs' => true, 'show_whatsapp' => true]));
    }

    public function edit(LandingPage $landingPage)
    {
        return $this->form($landingPage);
    }

    private function form(LandingPage $page)
    {
        $products = Product::active()->where('is_retail', true)->orderBy('name')->get(['id', 'name']);

        return view('admin.ecommerce.landing-pages.form', compact('page', 'products'));
    }

    public function store(Request $request)
    {
        $page = new LandingPage();
        $this->save($request, $page);

        return redirect()->route('admin.settings.ecommerce.landing-pages')->with('success', 'Landing page created.');
    }

    public function update(Request $request, LandingPage $landingPage)
    {
        $this->save($request, $landingPage);

        return redirect()->route('admin.settings.ecommerce.landing-pages')->with('success', 'Landing page saved.');
    }

    private function save(Request $request, LandingPage $page): void
    {
        $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('title')))]);
        $v = $request->validate([
            'title' => 'required|string|max:255',
            'slug' => ['required', 'string', 'max:100', Rule::unique('landing_pages', 'slug')->ignore($page->id)],
            'product_id' => 'required|exists:products,id',
            'headline' => 'required|string|max:255',
            'subheadline' => 'nullable|string|max:500',
            'offer_text' => 'nullable|string|max:255',
            'benefits' => 'nullable|string|max:3000',
            'body' => 'nullable|string|max:10000',
            'cta_text' => 'nullable|string|max:60',
            'hero_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:3072',
        ]);

        foreach (['show_reviews', 'show_faqs', 'show_whatsapp', 'is_active'] as $flag) {
            $v[$flag] = $request->boolean($flag);
        }

        if ($request->hasFile('hero_image')) {
            if ($page->hero_image && file_exists(public_path($page->hero_image))) {
                @unlink(public_path($page->hero_image));
            }
            $file = $request->file('hero_image');
            $name = 'lp-' . time() . '-' . Str::random(6) . '.' . $file->extension();
            $file->move(public_path('uploads/landing'), $name);
            $v['hero_image'] = 'uploads/landing/' . $name;
        } else {
            unset($v['hero_image']);
        }

        $page->fill($v)->save();
    }

    public function destroy(LandingPage $landingPage)
    {
        if ($landingPage->hero_image && file_exists(public_path($landingPage->hero_image))) {
            @unlink(public_path($landingPage->hero_image));
        }
        $landingPage->delete();

        return back()->with('success', 'Landing page deleted.');
    }
}
