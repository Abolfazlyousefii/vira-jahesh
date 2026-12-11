<div class="cp" x-data="productWorkspace" @catalog-search-reset.window="resetCatalogSearch($wire)" @catalog-image.window="showProductImage($event.detail)" @catalog-saved.window="dirty=false;saved=true" @catalog-filter-reset.window="selection=[];selectionAll=false;excluded=[]" @catalog-scroll-top.window="window.scrollTo({top:0,behavior:'instant'})">
    <x-workspace.feedback :notice="$notice ?: session('catalog-saved', '')" />
    @if($showForm)
        @include('catalog::livewire.product-editor')
    @else
        @include('catalog::livewire.product-list')
    @endif
</div>
