<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
	</main>

	<footer class="mx-auto max-w-7xl border-t border-line-200 px-4 py-5 text-xs text-ink-600 sm:px-6">
		&copy; <?= date('Y') ?> Primaderma · Prima Field — kunjungan, LogBook &amp; stok Beauty Advisor
	</footer>
</div>

<!-- Dialog konfirmasi umum -->
<div id="confirm-modal" class="fixed inset-0 z-[60] hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="alertdialog" aria-modal="true" aria-labelledby="confirm-title" aria-describedby="confirm-text">
	<div class="w-full max-w-md rounded-lg border border-line-300 bg-white shadow-xl">
		<div class="flex items-start gap-3 p-5">
			<span class="mt-0.5 shrink-0" data-confirm-icon="danger"><?= icon('warning', 'h-6 w-6 text-red-700') ?></span>
			<span class="mt-0.5 hidden shrink-0" data-confirm-icon="primary"><?= icon('check-circle', 'h-6 w-6 text-accent') ?></span>
			<div>
				<h3 id="confirm-title" class="text-base font-semibold text-ink-900" data-confirm-title>Yakin?</h3>
				<p id="confirm-text" class="mt-1 text-sm text-ink-700" data-confirm-text></p>
			</div>
		</div>
		<div class="flex flex-col-reverse gap-2 border-t border-line-200 px-5 py-4 sm:flex-row sm:justify-end">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="button" class="<?= UI_BTN_DANGER ?>" data-confirm-accept data-class-danger="<?= UI_BTN_DANGER ?>" data-class-primary="<?= UI_BTN_PRIMARY ?>">Ya, lanjutkan</button>
		</div>
	</div>
</div>

<!-- Dialog informasi (mis. kata sandi baru) -->
<div id="notice-modal" class="fixed inset-0 z-[60] hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="notice-title">
	<div class="w-full max-w-md rounded-lg border border-line-300 bg-white shadow-xl">
		<div class="flex items-start gap-3 p-5">
			<span class="mt-0.5 shrink-0"><?= icon('check-circle', 'h-6 w-6 text-brand-mint-700') ?></span>
			<div class="min-w-0 flex-1">
				<h3 id="notice-title" class="text-base font-semibold text-ink-900" data-notice-title></h3>
				<div class="mt-1 text-sm text-ink-700" data-notice-body></div>
			</div>
		</div>
		<div class="flex justify-end border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-modal-close>Mengerti</button>
		</div>
	</div>
</div>

<!-- Toast -->
<div id="toast" class="pointer-events-none fixed inset-x-0 bottom-[calc(5rem+env(safe-area-inset-bottom,0px))] z-[70] flex justify-center px-4 md:bottom-4" role="status" aria-live="polite">
	<div class="hidden max-w-md items-center gap-2 rounded-md bg-ink-900 px-4 py-3 text-sm font-medium text-white shadow-lg" data-toast-body></div>
</div>

<?php if ( ! empty($flash)) echo page_data('flash-data', $flash); ?>
<?= page_script('app') ?>
</body>
</html>
