<?php

namespace App\HTTP;

use CodeIgniter\HTTP\RedirectResponse as BaseRedirectResponse;

class RedirectResponse extends BaseRedirectResponse
{
    /**
     * withInput() bawaan menyimpan seluruh POST (argumennya diabaikan), jadi
     * password akan tersimpan polos di file sesi. Buang di sini untuk semua form.
     */
    public function withInput()
    {
        parent::withInput();

        $old         = session()->getFlashdata('_ci_old_input');
        $old['post'] = array_filter(
            $old['post'],
            static fn ($key): bool => ! str_contains((string) $key, 'password'),
            ARRAY_FILTER_USE_KEY
        );
        session()->setFlashdata('_ci_old_input', $old);

        return $this;
    }
}
