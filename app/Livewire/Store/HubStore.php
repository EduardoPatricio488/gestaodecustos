<?php

namespace App\Livewire\Store;

use App\Livewire\Store\Concerns\InteractsWithStore;
use App\Models\StoreBundle;
use App\Models\StoreProduct;
use App\Models\StorePurchase;
use App\Services\StoreCartService;
use App\Services\StoreCatalogService;
use App\Services\StoreCompareService;
use App\Services\StoreWishlistService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
class HubStore extends Component
{
    use InteractsWithStore;

    #[Url(as: 'tab')]
    public string $activeTab = 'personal';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'min')]
    public ?string $priceMin = null;

    #[Url(as: 'max')]
    public ?string $priceMax = null;

    #[Url(as: 'sort')]
    public string $sortBy = 'popular';

    public bool $onlyFeatured = false;

    public function mount(): void
    {
        if ($this->activeTab === 'business' && ! Auth::user()->isBusinessPlan()) {
            $this->redirect(route('hub.store', ['tab' => 'personal']), navigate: true);
        }
    }

    public function setTab(string $tab): void
    {
        if ($tab === 'business' && ! Auth::user()->isBusinessPlan()) {
            $this->dispatch('toast', variant: 'error', text: 'A Área Empresarial da loja requer o plano Business.');

            return;
        }

        $this->activeTab = $tab;
    }

    public function updatedSearch(): void
    {
    }

    public function updatedPriceMin(): void
    {
    }

    public function updatedPriceMax(): void
    {
    }

    public function updatedSortBy(): void
    {
    }

    public function updatedOnlyFeatured(): void
    {
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->priceMin = null;
        $this->priceMax = null;
        $this->sortBy = 'popular';
        $this->onlyFeatured = false;
    }

    public function render()
    {
        $catalog = app(StoreCatalogService::class);
        $cart = app(StoreCartService::class);
        $query = StoreProduct::query();

        $catalog->applyFilters($query, [
            'tab' => $this->activeTab,
            'search' => $this->search,
            'priceMin' => $this->priceMin,
            'priceMax' => $this->priceMax,
            'sortBy' => $this->sortBy,
            'onlyFeatured' => $this->onlyFeatured,
        ]);

        return view('livewire.store.hub-store', [
            'products' => $query->get(),
            'planProducts' => StoreProduct::where('is_active', true)->where('type', 'plan')->orderBy('price')->get(),
            'bundles' => StoreBundle::where('is_active', true)->with('products')->get(),
            'cartItems' => $cart->items(),
            'cartTotal' => $cart->total(),
            'cartCount' => $cart->count(),
            'wishlistIds' => app(StoreWishlistService::class)->ids(),
            'ownedProductIds' => Auth::check()
                ? StorePurchase::where('user_id', Auth::id())->where('payment_status', 'completed')->pluck('product_id')->all()
                : [],
            'hasBusinessPlan' => Auth::user()?->isBusinessPlan() ?? false,
            'compareCount' => app(StoreCompareService::class)->count(),
            'inventoryCount' => Auth::check()
                ? StorePurchase::where('user_id', Auth::id())->where('payment_status', 'completed')->count()
                : 0,
        ]);
    }
}
