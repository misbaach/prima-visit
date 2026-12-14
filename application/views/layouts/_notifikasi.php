<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Lonceng notifikasi v2 di header (Notification_model::for_user): dikelompokkan "Perlu tindakan" & "Informasi",
 * terbaru di atas, tiap item menuju halamannya lewat notifikasi/buka (sekaligus menandai dibaca).
 * Variabel: $notif (array item: key, group, waktu, icon, color, html, read, unit opsional), $units (unit kerja akun: label unit
 * ditampilkan hanya untuk akun dua unit)
 */
$unread = count(array_filter($notif, function ($n) { return ! $n['read']; }));
$groups = array_fill_keys(array_keys(Notification_model::GROUPS), array());
foreach ($notif as $n) $groups[$n['group']][] = $n;
?>
<div class="relative" data-notif>
	<button type="button" class="<?= UI_ICON_BTN ?> relative" aria-label="Notifikasi<?= $unread ? ' ('.$unread.' belum dibaca)' : '' ?>" data-dropdown-toggle="#notif-menu" data-notif-toggle>
		<?= icon('bell', 'h-5 w-5') ?>
		<?php if ($unread): ?><span class="absolute right-0.5 top-0.5 grid h-4 min-w-[1rem] place-items-center rounded-full bg-accent px-1 text-xs font-semibold leading-none text-white ring-2 ring-white tabular" data-notif-badge><?= $unread ?></span><?php endif; ?>
	</button>
	<div id="notif-menu" class="absolute -right-16 top-12 z-30 hidden w-[22rem] max-w-[calc(100vw-2rem)] overflow-hidden rounded-lg border border-line-300 bg-white shadow-lg sm:right-0" data-dropdown>
		<div class="flex items-center justify-between gap-3 border-b border-line-200 py-2 pl-4 pr-2">
			<div class="min-w-0">
				<p class="text-sm font-semibold text-ink-900">Notifikasi</p>
				<?php if ($notif): ?><p class="text-xs text-ink-600" data-notif-status aria-live="polite"><?= $unread ? $unread.' belum dibaca' : 'Semua sudah dibaca' ?></p><?php endif; ?>
			</div>
			<?php if ($unread): ?>
				<button type="button" class="inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-md px-2 text-xs font-semibold text-accent-strong transition-colors hover:bg-paper mouse:lg:min-h-9" data-notif-read-all><?= icon('check', 'h-4 w-4') ?> Tandai semua dibaca</button>
			<?php endif; ?>
		</div>
		<?php if ( ! $notif): ?>
			<p class="px-4 py-8 text-center text-sm text-ink-600">Tidak ada notifikasi.</p>
		<?php else: ?>
		<div class="scrollbar-thin max-h-[min(70vh,30rem)] overflow-y-auto">
			<?php foreach (Notification_model::GROUPS as $g => $label): if ( ! $groups[$g]) continue; ?>
				<section aria-labelledby="notif-g-<?= $g ?>" data-notif-group="<?= $g ?>">
					<h3 id="notif-g-<?= $g ?>" class="sticky top-0 z-10 flex items-center justify-between border-b border-line-200 bg-paper px-4 py-1.5 text-xs font-semibold text-ink-700">
						<?= $label ?> <span class="font-medium text-ink-600 tabular"><?= count($groups[$g]) ?></span>
					</h3>
					<ul class="divide-y divide-line-200 text-sm">
						<?php foreach ($groups[$g] as $n): ?>
							<li>
								<a href="<?= html_escape(site_url('notifikasi/buka?k='.rawurlencode($n['key']))) ?>" class="flex gap-3 px-4 py-3 transition-colors hover:bg-paper <?= $n['read'] ? '' : 'bg-brand-pink-50' ?>"
									data-notif-item="<?= $n['read'] ? 'read' : 'unread' ?>" data-notif-key="<?= html_escape($n['key']) ?>">
									<?= icon($n['icon'], 'mt-0.5 h-5 w-5 shrink-0 '.($n['read'] ? 'text-ink-500' : $n['color'])) ?>
									<span class="min-w-0 flex-1">
										<?php if (count($units) > 1 && isset($n['unit'])): ?><span class="mb-0.5 block text-xs font-semibold text-ink-600" data-notif-unit><?= html_escape(Work_unit::LABELS[$n['unit']]) ?></span><?php endif; ?>
										<span class="block text-ink-700"><?= $n['html'] ?></span>
										<?php if ($n['waktu']): ?><time datetime="<?= html_escape(date('c', strtotime($n['waktu']))) ?>" title="<?= html_escape(tanggal_indo($n['waktu']).' '.date('H.i', strtotime($n['waktu']))) ?>" class="mt-0.5 block text-xs text-ink-600 tabular" data-notif-time><?= waktu_lalu($n['waktu']) ?></time><?php endif; ?>
									</span>
									<?php if ( ! $n['read']): ?><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-accent" data-notif-dot><span class="sr-only">Belum dibaca</span></span><?php endif; ?>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endforeach; ?>
		</div>
		<p class="border-t border-line-200 px-4 py-2 text-xs text-ink-600">Ketuk notifikasi untuk membuka halamannya — otomatis ditandai dibaca.</p>
		<?php endif; ?>
	</div>
</div>
