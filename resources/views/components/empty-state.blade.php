@props(['icon' => 'leaf', 'title', 'text' => null])

{{-- Пустое состояние: значок, заголовок, пояснение и необязательная кнопка в слоте --}}
<div {{ $attributes->merge(['class' => 'empty']) }}>
    <div class="empty__icon"><x-icon :name="$icon" /></div>
    <h3 class="empty__title">{{ $title }}</h3>
    @if ($text)
        <p class="empty__text">{{ $text }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="empty__action">{{ $slot }}</div>
    @endif
</div>
