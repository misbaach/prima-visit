<?php defined('BASEPATH') OR exit('No direct script access allowed'); /** Tombol "Lihat" yang menempel di kanan isian kata sandi. Variabel: $target (id input) */ ?>
<button type="button" class="-ml-px inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-r-md border border-line-500 bg-paper px-3 text-sm font-semibold text-ink-700 transition-colors hover:bg-line-100 hover:text-ink-900 focus-visible:relative focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent mouse:lg:min-h-10"
	aria-controls="<?= $target ?>" data-password-toggle>
	<span data-icon-show><?= icon('eye', 'h-4 w-4') ?></span><span class="hidden" data-icon-hide><?= icon('eye-slash', 'h-4 w-4') ?></span>
	<span data-toggle-label>Lihat</span><span class="sr-only"> kata sandi</span>
</button>
