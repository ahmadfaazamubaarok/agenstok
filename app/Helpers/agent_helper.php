<?php

use App\Enums\UserRole;
use App\Libraries\TenantContext;

if (! function_exists('can_ask_agent')) {
    /**
     * Pengguna yang punya akses chat agen (owner & admin gudang di halaman tenant).
     */
    function can_ask_agent(): bool
    {
        if (TenantContext::isPlatform()) {
            return false;
        }

        return in_array((string) session()->get('auth_role'), [UserRole::OWNER, UserRole::WAREHOUSE_ADMIN], true);
    }
}

if (! function_exists('ask_agent_button')) {
    /**
     * Tombol "Tanya Agen" kontekstual: membuka chat agen dengan pertanyaan yang sudah terisi
     * sesuai halaman yang sedang dibuka.
     *
     * @param string $variant '' (normal), 'sm' (kecil), atau 'icon' (kecil tanpa teks, untuk baris tabel)
     */
    function ask_agent_button(string $prompt, string $label = 'Tanya Agen', string $variant = ''): string
    {
        if (! can_ask_agent() || trim($prompt) === '') {
            return '';
        }

        $classes = 'btn btn-ask-agent' . ($variant !== '' ? ' btn-sm btn-ask-agent--' . $variant : '');
        $icon    = '<svg class="btn-ask-agent-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">'
            . '<path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z"/></svg>';
        $text    = $variant === 'icon' ? '' : '<span>' . esc($label) . '</span>';

        return '<button type="button" class="' . $classes . '" data-ask-agent="' . esc($prompt) . '"'
            . ' title="' . esc('Tanya agen: ' . $prompt) . '" aria-label="' . esc($label . ': ' . $prompt) . '">'
            . $icon . $text . '</button>';
    }
}
