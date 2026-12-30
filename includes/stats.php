<?php
/**
 * Statistika za izbor tema mesečnih kampanja i izvoz u CSV.
 * Broje se samo objavljene (proverene) prijave.
 * Vremena ($r['ts']) su lokalno vreme sajta zapisano kao UTC timestamp — zato gmdate().
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'mzmp_stats_menu' );
function mzmp_stats_menu() {
	add_submenu_page(
		'edit.php?post_type=' . MZMP_CPT,
		__( 'Statistika', 'mz-mapa-problema' ),
		__( 'Statistika', 'mz-mapa-problema' ),
		'edit_mzmp_prijave',
		'mzmp-statistika',
		'mzmp_render_stats_page',
		2
	);
}

function mzmp_month_name( $ym ) {
	$m = array( 'jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'avg', 'sep', 'okt', 'nov', 'dec' );
	list( $y, $mo ) = explode( '-', $ym );
	return $m[ (int) $mo - 1 ] . ' ' . $y;
}

/**
 * Sve objavljene prijave kao jednostavni nizovi (jedan upit + keš meta podataka).
 */
function mzmp_stats_rows() {
	$posts = get_posts(
		array(
			'post_type'              => MZMP_CPT,
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => true,
		)
	);
	$rows = array();
	foreach ( $posts as $p ) {
		$term   = mzmp_get_post_type_term( $p->ID );
		$adresa = (string) get_post_meta( $p->ID, '_mzmp_adresa', true );
		$rows[] = array(
			'id'      => $p->ID,
			'ts'      => strtotime( $p->post_date ),
			'ym'      => substr( $p->post_date, 0, 7 ),
			'tip'     => $term ? (int) $term->term_id : 0,
			'adresa'  => $adresa,
			'ulica'   => mzmp_street_name( $adresa ),
			'potvrde' => (int) get_post_meta( $p->ID, '_mzmp_potvrde', true ),
			'post'    => $p,
		);
	}
	return $rows;
}

function mzmp_period_options() {
	return array(
		'30'     => __( 'poslednjih 30 dana', 'mz-mapa-problema' ),
		'90'     => __( 'poslednja 3 meseca', 'mz-mapa-problema' ),
		'godina' => __( 'ova godina', 'mz-mapa-problema' ),
		'sve'    => __( 'sve vreme', 'mz-mapa-problema' ),
	);
}

function mzmp_period_start( $period ) {
	$now = current_time( 'timestamp' );
	if ( '30' === $period || '90' === $period ) {
		return $now - (int) $period * DAY_IN_SECONDS;
	}
	if ( 'godina' === $period ) {
		return strtotime( current_time( 'Y' ) . '-01-01 00:00:00' );
	}
	return 0;
}

function mzmp_render_stats_page() {
	if ( ! current_user_can( 'edit_mzmp_prijave' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$period  = isset( $_GET['period'] ) ? sanitize_key( $_GET['period'] ) : '90';
	$periods = mzmp_period_options();
	if ( ! isset( $periods[ $period ] ) ) {
		$period = '90';
	}
	$from  = mzmp_period_start( $period );
	$rows  = mzmp_stats_rows();
	$types = mzmp_get_types();
	$tmap  = array();
	foreach ( $types as $t ) {
		$tmap[ $t['id'] ] = $t;
	}

	// Poslednjih 6 meseci, od najstarijeg ka tekućem.
	$months = array();
	for ( $i = 5; $i >= 0; $i-- ) {
		$months[] = gmdate( 'Y-m', strtotime( current_time( 'Y-m-01' ) . " -$i month" ) );
	}
	$cur  = $months[5];
	$prev = $months[4];

	$by_type_month = array();
	$by_type_total = array();
	$month_total   = array_fill_keys( $months, 0 );
	$potvrde_sum   = 0;
	foreach ( $rows as $r ) {
		$by_type_total[ $r['tip'] ] = ( isset( $by_type_total[ $r['tip'] ] ) ? $by_type_total[ $r['tip'] ] : 0 ) + 1;
		if ( isset( $month_total[ $r['ym'] ] ) ) {
			$month_total[ $r['ym'] ]++;
			$by_type_month[ $r['tip'] ][ $r['ym'] ] = ( isset( $by_type_month[ $r['tip'] ][ $r['ym'] ] ) ? $by_type_month[ $r['tip'] ][ $r['ym'] ] : 0 ) + 1;
		}
		$potvrde_sum += $r['potvrde'];
	}
	$max_cell = 1;
	foreach ( $by_type_month as $m ) {
		$max_cell = max( $max_cell, max( $m ) );
	}

	$in_period = array_filter(
		$rows,
		function ( $r ) use ( $from ) {
			return $r['ts'] >= $from;
		}
	);

	// Ulice.
	$streets = array();
	foreach ( $in_period as $r ) {
		$k = mb_strtolower( $r['ulica'] );
		if ( ! isset( $streets[ $k ] ) ) {
			$streets[ $k ] = array( 'naziv' => $r['ulica'], 'broj' => 0, 'potvrde' => 0, 'tipovi' => array() );
		}
		$streets[ $k ]['broj']++;
		$streets[ $k ]['potvrde'] += $r['potvrde'];
		$streets[ $k ]['tipovi'][ $r['tip'] ] = ( isset( $streets[ $k ]['tipovi'][ $r['tip'] ] ) ? $streets[ $k ]['tipovi'][ $r['tip'] ] : 0 ) + 1;
	}
	uasort(
		$streets,
		function ( $a, $b ) {
			return $b['broj'] === $a['broj'] ? $b['potvrde'] - $a['potvrde'] : $b['broj'] - $a['broj'];
		}
	);
	$streets = array_slice( $streets, 0, 15 );

	// Tipovi u izabranom periodu (prijave + potvrde).
	$type_period = array();
	foreach ( $in_period as $r ) {
		if ( ! isset( $type_period[ $r['tip'] ] ) ) {
			$type_period[ $r['tip'] ] = array( 'broj' => 0, 'potvrde' => 0 );
		}
		$type_period[ $r['tip'] ]['broj']++;
		$type_period[ $r['tip'] ]['potvrde'] += $r['potvrde'];
	}
	uasort(
		$type_period,
		function ( $a, $b ) {
			return ( $b['broj'] + $b['potvrde'] ) - ( $a['broj'] + $a['potvrde'] );
		}
	);
	$type_max = 1;
	foreach ( $type_period as $tp ) {
		$type_max = max( $type_max, $tp['broj'] + $tp['potvrde'] );
	}

	// Najpotvrđenije prijave.
	$top = $in_period;
	usort(
		$top,
		function ( $a, $b ) {
			return $b['potvrde'] === $a['potvrde'] ? $b['ts'] - $a['ts'] : $b['potvrde'] - $a['potvrde'];
		}
	);
	$top = array_slice(
		array_filter(
			$top,
			function ( $r ) {
				return $r['potvrde'] > 0;
			}
		),
		0,
		10
	);

	$map_url  = mzmp_opt( 'map_page_url' );
	$base_url = admin_url( 'edit.php?post_type=' . MZMP_CPT . '&page=mzmp-statistika' );
	$diff     = $month_total[ $cur ] - $month_total[ $prev ];
	?>
	<div class="wrap mzmp-stat">
		<h1><?php echo esc_html( mzmp_opt( 'naziv' ) ); ?> — <?php esc_html_e( 'statistika', 'mz-mapa-problema' ); ?></h1>
		<p class="description"><?php esc_html_e( 'Broje se samo proverene (objavljene) prijave. „Potvrde” su klikovi građana na „I ja vidim ovaj problem”.', 'mz-mapa-problema' ); ?></p>

		<div class="mzmp-kartice">
			<div class="mzmp-kartica"><span><?php esc_html_e( 'Ukupno prijava', 'mz-mapa-problema' ); ?></span><strong><?php echo count( $rows ); ?></strong></div>
			<div class="mzmp-kartica"><span><?php echo esc_html( mzmp_month_name( $cur ) ); ?> <?php esc_html_e( '(mesec u toku)', 'mz-mapa-problema' ); ?></span><strong><?php echo (int) $month_total[ $cur ]; ?></strong>
				<em class="<?php echo $diff > 0 ? 'gore' : ( $diff < 0 ? 'dole' : '' ); ?>"><?php echo esc_html( ( $diff > 0 ? '+' : '' ) . $diff . ' ' . __( 'u odnosu na', 'mz-mapa-problema' ) . ' ' . mzmp_month_name( $prev ) ); ?></em></div>
			<div class="mzmp-kartica"><span><?php esc_html_e( 'Ukupno potvrda', 'mz-mapa-problema' ); ?></span><strong><?php echo (int) $potvrde_sum; ?></strong></div>
			<div class="mzmp-kartica"><span><?php esc_html_e( 'Čeka proveru', 'mz-mapa-problema' ); ?></span><strong><?php echo (int) wp_count_posts( MZMP_CPT )->pending; ?></strong></div>
		</div>

		<h2><?php esc_html_e( 'Prijave po tipu i mesecu', 'mz-mapa-problema' ); ?></h2>
		<table class="widefat striped mzmp-tabela">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Tip problema', 'mz-mapa-problema' ); ?></th>
					<?php foreach ( $months as $m ) : ?>
						<th class="num"><?php echo esc_html( mzmp_month_name( $m ) ); ?></th>
					<?php endforeach; ?>
					<th class="num" title="<?php esc_attr_e( 'Tekući mesec u odnosu na prethodni. Tekući mesec još traje, pa je broj još nepotpun.', 'mz-mapa-problema' ); ?>"><?php esc_html_e( 'Promena*', 'mz-mapa-problema' ); ?></th>
					<th class="num"><?php esc_html_e( 'Ukupno', 'mz-mapa-problema' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $types as $t ) : ?>
					<?php
					$tm = isset( $by_type_month[ $t['id'] ] ) ? $by_type_month[ $t['id'] ] : array();
					$tt = isset( $by_type_total[ $t['id'] ] ) ? $by_type_total[ $t['id'] ] : 0;
					if ( ! $tt ) {
						continue;
					}
					$d = ( isset( $tm[ $cur ] ) ? $tm[ $cur ] : 0 ) - ( isset( $tm[ $prev ] ) ? $tm[ $prev ] : 0 );
					?>
					<tr>
						<td><span class="mzmp-tacka" style="background:<?php echo esc_attr( $t['boja'] ); ?>"></span><?php echo esc_html( $t['naziv'] ); ?></td>
						<?php foreach ( $months as $m ) : ?>
							<?php $v = isset( $tm[ $m ] ) ? $tm[ $m ] : 0; ?>
							<td class="num" style="--a:<?php echo esc_attr( round( $v / $max_cell, 2 ) ); ?>"><?php echo $v ? (int) $v : '·'; ?></td>
						<?php endforeach; ?>
						<td class="num <?php echo $d > 0 ? 'gore' : ( $d < 0 ? 'dole' : '' ); ?>"><?php echo $d ? esc_html( ( $d > 0 ? '▲ +' : '▼ ' ) . $d ) : '—'; ?></td>
						<td class="num"><strong><?php echo (int) $tt; ?></strong></td>
					</tr>
				<?php endforeach; ?>
				<tr class="mzmp-zbir">
					<td><strong><?php esc_html_e( 'Ukupno', 'mz-mapa-problema' ); ?></strong></td>
					<?php foreach ( $months as $m ) : ?>
						<td class="num"><strong><?php echo (int) $month_total[ $m ]; ?></strong></td>
					<?php endforeach; ?>
					<td></td>
					<td class="num"><strong><?php echo count( $rows ); ?></strong></td>
				</tr>
			</tbody>
		</table>
		<p class="description">* <?php esc_html_e( 'Tekući mesec u odnosu na prethodni. Dok mesec traje, broj je nepotpun — pouzdano poređenje je na kraju meseca.', 'mz-mapa-problema' ); ?></p>

		<form method="get" class="mzmp-period">
			<input type="hidden" name="post_type" value="<?php echo esc_attr( MZMP_CPT ); ?>">
			<input type="hidden" name="page" value="mzmp-statistika">
			<label><strong><?php esc_html_e( 'Liste ispod prikazuju period:', 'mz-mapa-problema' ); ?></strong>
				<select name="period" onchange="this.form.submit()">
					<?php foreach ( $periods as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $period, $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<noscript><button class="button"><?php esc_html_e( 'Prikaži', 'mz-mapa-problema' ); ?></button></noscript>
			<span class="description"><?php echo esc_html( sprintf( __( '%d prijava u ovom periodu', 'mz-mapa-problema' ), count( $in_period ) ) ); ?></span>
		</form>

		<div class="mzmp-dve">
			<div>
				<h2><?php esc_html_e( 'Tipovi problema', 'mz-mapa-problema' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Prijave + potvrde — gruba mera koliko neki problem muči građane.', 'mz-mapa-problema' ); ?></p>
				<?php if ( ! $type_period ) : ?>
					<p><?php esc_html_e( 'Nema prijava u ovom periodu.', 'mz-mapa-problema' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $type_period as $tid => $tp ) : ?>
					<?php
					$t = isset( $tmap[ $tid ] ) ? $tmap[ $tid ] : array( 'naziv' => '—', 'boja' => '#999', 'slug' => '' );
					$w = round( ( $tp['broj'] + $tp['potvrde'] ) / $type_max * 100 );
					$link = $map_url ? add_query_arg( array( 'tip' => $t['slug'], 'period' => $period ), $map_url ) : '';
					?>
					<div class="mzmp-traka">
						<div class="mzmp-traka__naziv">
							<span><span class="mzmp-tacka" style="background:<?php echo esc_attr( $t['boja'] ); ?>"></span><?php echo esc_html( $t['naziv'] ); ?></span>
							<span>
								<?php echo esc_html( sprintf( __( '%1$d prijava, %2$d potvrda', 'mz-mapa-problema' ), $tp['broj'], $tp['potvrde'] ) ); ?>
								<?php if ( $link ) : ?> · <a href="<?php echo esc_url( $link ); ?>" target="_blank"><?php esc_html_e( 'na mapi', 'mz-mapa-problema' ); ?></a><?php endif; ?>
							</span>
						</div>
						<div class="mzmp-traka__bar"><span style="width:<?php echo (int) $w; ?>%;background:<?php echo esc_attr( $t['boja'] ); ?>"></span></div>
					</div>
				<?php endforeach; ?>
			</div>

			<div>
				<h2><?php esc_html_e( 'Ulice sa najviše prijava', 'mz-mapa-problema' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Ulica se prepoznaje iz adrese, bez kućnog broja.', 'mz-mapa-problema' ); ?></p>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Ulica', 'mz-mapa-problema' ); ?></th><th class="num"><?php esc_html_e( 'Prijava', 'mz-mapa-problema' ); ?></th><th class="num"><?php esc_html_e( 'Potvrda', 'mz-mapa-problema' ); ?></th><th><?php esc_html_e( 'Najčešće', 'mz-mapa-problema' ); ?></th></tr></thead>
					<tbody>
					<?php if ( ! $streets ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'Nema prijava u ovom periodu.', 'mz-mapa-problema' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $streets as $s ) : ?>
						<?php
						arsort( $s['tipovi'] );
						$top_tip = key( $s['tipovi'] );
						$link    = $map_url ? add_query_arg( array( 'q' => $s['naziv'], 'period' => $period ), $map_url ) : '';
						?>
						<tr>
							<td><?php echo $link ? '<a href="' . esc_url( $link ) . '" target="_blank">' . esc_html( $s['naziv'] ) . '</a>' : esc_html( $s['naziv'] ); ?></td>
							<td class="num"><?php echo (int) $s['broj']; ?></td>
							<td class="num"><?php echo (int) $s['potvrde']; ?></td>
							<td><?php echo isset( $tmap[ $top_tip ] ) ? '<span class="mzmp-tacka" style="background:' . esc_attr( $tmap[ $top_tip ]['boja'] ) . '"></span>' . esc_html( $tmap[ $top_tip ]['naziv'] ) : ''; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>

		<h2><?php esc_html_e( 'Najviše potvrđene prijave', 'mz-mapa-problema' ); ?></h2>
		<table class="widefat striped">
			<thead><tr><th class="num"><?php esc_html_e( 'Potvrda', 'mz-mapa-problema' ); ?></th><th><?php esc_html_e( 'Adresa', 'mz-mapa-problema' ); ?></th><th><?php esc_html_e( 'Tip', 'mz-mapa-problema' ); ?></th><th><?php esc_html_e( 'Prijavljeno', 'mz-mapa-problema' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php if ( ! $top ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'U ovom periodu još niko nije potvrdio nijednu prijavu.', 'mz-mapa-problema' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $top as $r ) : ?>
				<tr>
					<td class="num"><strong><?php echo (int) $r['potvrde']; ?></strong></td>
					<td><a href="<?php echo esc_url( get_edit_post_link( $r['id'] ) ); ?>"><?php echo esc_html( $r['adresa'] ); ?></a></td>
					<td><?php echo isset( $tmap[ $r['tip'] ] ) ? '<span class="mzmp-tacka" style="background:' . esc_attr( $tmap[ $r['tip'] ]['boja'] ) . '"></span>' . esc_html( $tmap[ $r['tip'] ]['naziv'] ) : ''; ?></td>
					<td><?php echo esc_html( gmdate( 'j. n. Y.', $r['ts'] ) ); ?></td>
					<td><?php if ( $map_url ) : ?><a href="<?php echo esc_url( trailingslashit( $map_url ) . '#prijava-' . $r['id'] ); ?>" target="_blank"><?php esc_html_e( 'na mapi', 'mz-mapa-problema' ); ?></a><?php endif; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h2 id="izvoz"><?php esc_html_e( 'Izvoz u tabelu (CSV)', 'mz-mapa-problema' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Za analizu u Excelu ili Google Sheets, ili kao prilog dopisu instituciji. Lični podaci podnosilaca se ne izvoze.', 'mz-mapa-problema' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mzmp-izvoz">
			<input type="hidden" name="action" value="mzmp_izvoz">
			<?php wp_nonce_field( 'mzmp_izvoz' ); ?>
			<label><?php esc_html_e( 'Od', 'mz-mapa-problema' ); ?> <input type="date" name="od"></label>
			<label><?php esc_html_e( 'Do', 'mz-mapa-problema' ); ?> <input type="date" name="do"></label>
			<label><?php esc_html_e( 'Tip', 'mz-mapa-problema' ); ?>
				<select name="tip">
					<option value="0"><?php esc_html_e( 'Svi tipovi', 'mz-mapa-problema' ); ?></option>
					<?php foreach ( $types as $t ) : ?>
						<option value="<?php echo (int) $t['id']; ?>"><?php echo esc_html( $t['naziv'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Preuzmi CSV', 'mz-mapa-problema' ); ?></button>
		</form>
		<?php if ( ! $map_url ) : ?>
			<p class="description"><?php esc_html_e( 'Savet: upišite adresu stranice sa mapom u Podešavanjima — tada ovde dobijate linkove „na mapi”, a u izvozu link za svaku prijavu.', 'mz-mapa-problema' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
}

add_action( 'admin_post_mzmp_izvoz', 'mzmp_handle_export' );
function mzmp_handle_export() {
	check_admin_referer( 'mzmp_izvoz' );
	if ( ! current_user_can( 'edit_mzmp_prijave' ) ) {
		wp_die( esc_html__( 'Nemate dozvolu.', 'mz-mapa-problema' ) );
	}
	$od  = isset( $_POST['od'] ) ? sanitize_text_field( wp_unslash( $_POST['od'] ) ) : '';
	$do  = isset( $_POST['do'] ) ? sanitize_text_field( wp_unslash( $_POST['do'] ) ) : '';
	$tip = isset( $_POST['tip'] ) ? (int) $_POST['tip'] : 0;
	$od  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $od ) ? strtotime( $od . ' 00:00:00' ) : 0;
	$do  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $do ) ? strtotime( $do . ' 23:59:59' ) : PHP_INT_MAX;

	$types = array();
	foreach ( mzmp_get_types() as $t ) {
		$types[ $t['id'] ] = $t['naziv'];
	}
	$map_url = mzmp_opt( 'map_page_url' );

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( sanitize_title( mzmp_opt( 'naziv' ) ) . '-' . wp_date( 'Y-m-d' ) ) . '.csv"' );

	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // BOM, da Excel ispravno prikaže č, ć, š, ž, đ.
	$sep = ';';
	fputcsv( $out, array( 'ID', 'Datum prijave', 'Tip', 'Adresa', 'Ulica', 'Opis', 'Potvrde', 'Napomena', 'Geografska širina', 'Geografska dužina', 'Fotografija', 'Link na mapi', 'Dodate fotografije' ), $sep );
	foreach ( mzmp_stats_rows() as $r ) {
		if ( $r['ts'] < $od || $r['ts'] > $do || ( $tip && $r['tip'] !== $tip ) ) {
			continue;
		}
		$foto = (int) get_post_meta( $r['id'], '_mzmp_foto', true );
		fputcsv(
			$out,
			array(
				$r['id'],
				gmdate( 'd.m.Y. H:i', $r['ts'] ),
				isset( $types[ $r['tip'] ] ) ? $types[ $r['tip'] ] : '',
				$r['adresa'],
				$r['ulica'],
				$r['post']->post_content,
				$r['potvrde'],
				(string) get_post_meta( $r['id'], '_mzmp_napomena', true ),
				get_post_meta( $r['id'], '_mzmp_lat', true ),
				get_post_meta( $r['id'], '_mzmp_lng', true ),
				$foto ? wp_get_attachment_url( $foto ) : '',
				$map_url ? trailingslashit( $map_url ) . '#prijava-' . $r['id'] : '',
				implode( ' ', array_filter( array_map( 'wp_get_attachment_url', mzmp_foto_ids( $r['id'], '_mzmp_foto_dodata' ) ) ) ),
			),
			$sep
		);
	}
	fclose( $out );
	exit;
}
