<button {{ $attributes->merge([
    'type' => 'submit',
    'class' => 'aq-button-danger'
]) }}>
    {{ $slot }}
</button>
