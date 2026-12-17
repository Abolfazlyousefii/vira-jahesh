<div class="tr-person" x-data="{ picking:false }" @click.outside="picking=false" @keydown.escape.stop="picking=false; $refs.party?.focus()" @focusout="if (!$el.contains($event.relatedTarget)) picking=false">
    <label for="cq-person">{{ $label }}</label>
    @if($party)
        <button type="button" class="tr-selected" id="cq-person" wire:click="choose" title="تغییر شخص">
            <i data-lucide="user-round"></i><strong>{{ $party->name }}</strong><bdi dir="ltr">{{ $party->code }}</bdi><i data-lucide="x"></i>
        </button>
    @else
        <div class="tr-search"><i data-lucide="search"></i><input id="cq-person" autocomplete="off" type="search" x-ref="party" maxlength="80"
            placeholder="نام یا کد شخص را جست‌وجو کنید" wire:model.live.debounce.200ms="search" @click="picking=true" @input="picking=true"
            @keydown.down.prevent="picking=true; $nextTick(() => $refs.people.querySelector('button')?.focus())" :aria-expanded="picking" aria-controls="cq-people"></div>
        <div x-cloak x-show="picking" class="tr-people" id="cq-people" x-ref="people" @keydown.down.prevent="$event.target.nextElementSibling?.focus()" @keydown.up.prevent="$event.target.previousElementSibling ? $event.target.previousElementSibling.focus() : $refs.party.focus()">
            <div wire:key="cq-query-{{ md5($search) }}" x-data="{ resultQuery: @js($search) }">
                <p role="status" x-show="resultQuery !== $wire.search">در حال جست‌وجو…</p>
                <div x-show="resultQuery === $wire.search">
                    @forelse($people as $person)
                        <button type="button" wire:key="cq-person-{{ $person->id }}" wire:click="choose({{ $person->id }})" wire:loading.attr="disabled" wire:target="search">{{ $person->name }}<bdi dir="ltr">{{ $person->code }}</bdi></button>
                    @empty<p>شخص فعالی پیدا نشد.</p>@endforelse
                </div>
            </div>
        </div>
    @endif
</div>
