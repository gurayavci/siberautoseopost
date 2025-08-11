<?php
/**
 * Admin: Logs (DB tabanlı)
 * Author: SiberMimar 'Güray Avcı'
 */
namespace SiberMimar\SEOSuite\Admin;
if ( ! defined('ABSPATH') ) { exit; }

use SiberMimar\SEOSuite\Support\Logger;

final class LogsPage {

	public static function render() : void {
		if ( ! current_user_can('sm_suite_view_logs') ) { return; }

		// Filtre al
		$q       = isset($_GET['q']) ? sanitize_text_field($_GET['q']) : '';
		$level   = isset($_GET['level']) ? sanitize_text_field($_GET['level']) : '';
		$channel = isset($_GET['channel']) ? sanitize_text_field($_GET['channel']) : '';
		$page    = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;

		$res = Logger::query([
			'q' => $q, 'level' => $level, 'channel' => $channel,
			'page' => $page, 'per_page' => 25
		]);

		$total = $res['total']; $pp = $res['per_page']; $rows = $res['rows'];
		$pages = max(1, ceil($total / $pp));

		?>
		<div class="wrap sm-suite">
			<h1 class="sm-h1">Loglar</h1>

			<div class="sm-card">
				<h2>Filtre</h2>
				<form method="get">
					<input type="hidden" name="page" value="sm-suite-logs">
					<p>
						<input type="text" name="q" class="regular-text" placeholder="Mesaj/Context ara" value="<?php echo esc_attr($q); ?>">
						<select name="level">
							<option value="">— Seviye —</option>
							<?php foreach (['debug','info','warn','error'] as $lv): ?>
								<option value="<?php echo esc_attr($lv); ?>" <?php selected($level,$lv); ?>><?php echo esc_html(strtoupper($lv)); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="text" name="channel" class="regular-text" placeholder="Kanal (runner, scheduler, auto_writer...)" value="<?php echo esc_attr($channel); ?>">
						<button class="button">Uygula</button>
						<a class="button" href="<?php echo esc_url( admin_url('admin.php?page=sm-suite-logs') ); ?>">Sıfırla</a>
					</p>
				</form>
			</div>

			<table class="widefat striped">
				<thead>
					<tr>
						<th style="width:110px">Tarih</th>
						<th style="width:80px">Seviye</th>
						<th style="width:150px">Kanal</th>
						<th>Mesaj</th>
						<th style="width:120px">Ref</th>
					</tr>
				</thead>
				<tbody>
					<?php if (empty($rows)): ?>
						<tr><td colspan="5">Kayıt bulunamadı.</td></tr>
					<?php else: foreach ($rows as $r): ?>
						<tr>
							<td><?php echo esc_html( date_i18n('Y-m-d H:i', strtotime($r['timestamp'])) ); ?></td>
							<td><code><?php echo esc_html(strtoupper($r['level'])); ?></code></td>
							<td><?php echo esc_html($r['channel']); ?></td>
							<td>
								<div><?php echo esc_html($r['message']); ?></div>
								<?php if (!empty($r['context'])): ?>
									<details><summary>context</summary><pre class="code"><?php echo esc_html($r['context']); ?></pre></details>
								<?php endif; ?>
							</td>
							<td><?php echo $r['ref_id'] ? intval($r['ref_id']) : '—'; ?></td>
						</tr>
					<?php endforeach; endif; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ): ?>
				<div class="tablenav">
					<div class="tablenav-pages">
						<span class="displaying-num"><?php echo intval($total); ?> kayıt</span>
						<span class="pagination-links">
							<?php
							$base = remove_query_arg('paged');
							for($p=1;$p<=$pages;$p++){
								$url = esc_url(add_query_arg('paged',$p,$base));
								$cls = $p==$page ? ' class="button-primary button"' : ' class="button"';
								echo '<a'.$cls.' href="'.$url.'">'.$p.'</a> ';
							}
							?>
						</span>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
