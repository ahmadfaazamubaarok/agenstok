<?php if (session()->get('auth_role') === \App\Enums\UserRole::OWNER && session()->get('impersonator_id') === null): ?>
    <div class="gemini-help">
        <p><?= lang('Gemini.intro') ?></p>
        <a href="/agent/settings#gemini" class="btn btn-primary"><?= lang('Gemini.setup') ?></a>
        <a href="/docs" class="btn btn-outline" target="_blank" rel="noopener"><?= lang('Gemini.docs') ?></a>
    </div>
<?php else: ?>
    <p><?= lang('Gemini.disabled') ?></p>
<?php endif; ?>
