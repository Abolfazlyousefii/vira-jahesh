<x-layouts.panel title="پیش‌نمایش کالاهای انبار">
    {{-- Keep the prototype and its sample data outside the application bundle. --}}
    @php($assets = base_path('Modules/Catalog/resources/assets/preview/'))
    <script>
        {!! file_get_contents($assets.'illustrations.js') !!}
        {!! file_get_contents($assets.'model.js') !!}
        {!! file_get_contents($assets.'workspace.js') !!}
    </script>
    <div id="vc-goods" dir="rtl" x-data="viraCatalogPreview()" x-cloak
         @keydown.window="if ($event.key === '/' && !editing && !document.querySelector('dialog[open]') && !['INPUT','TEXTAREA','SELECT'].includes($event.target.tagName)) { $event.preventDefault(); $refs.lookup.focus() }">
        <section x-show="!editing">
            @include('catalog::preview.directory')
        </section>
        <section x-show="editing">
            @include('catalog::preview.editor')
        </section>
        @include('catalog::preview.profile')
        <dialog class="vd-modal vd-confirm" x-ref="confirm" aria-labelledby="vc-confirm">
            <h2 id="vc-confirm">تأیید تغییر در دمو</h2>
            <p x-text="picker"></p>
            <div class="vd-actions">
                <button class="vd-btn" autofocus @click="$refs.confirm.close()">انصراف</button>
                <button class="vd-btn primary" @click="accept()">تأیید تغییر</button>
            </div>
        </dialog>
        <div class="vd-toast" role="status" x-show="message" x-transition.opacity x-text="message"></div>
    </div>
</x-layouts.panel>
