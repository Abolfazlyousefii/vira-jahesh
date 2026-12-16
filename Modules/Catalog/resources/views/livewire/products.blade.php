<div id="vc-goods" dir="rtl" class="cp vc-live" x-data="productWorkspace" @keydown.window="if ($event.key==='/' && !document.querySelector('dialog[open]') && !['INPUT','SELECT','TEXTAREA'].includes($event.target.tagName) && document.querySelector('[data-catalog-search]')) { $event.preventDefault(); document.querySelector('[data-catalog-search]').focus() }" @catalog-search-reset.window="resetCatalogSearch($wire)" @catalog-image.window="showProductImage($event.detail)" @catalog-saved.window="dirty=false;saved=true" @catalog-filter-reset.window="selection=[];selectionAll=false;excluded=[]" @catalog-scroll-top.window="window.scrollTo({top:0,behavior:'instant'})">
    <x-workspace.feedback :notice="$notice ?: session('catalog-saved', '')" />
    @if($showForm)
        @include('catalog::livewire.product-editor')
    @else
        @include('catalog::livewire.product-list')
    @endif
</div>
