<?php
/**
 * Javni deo: shortcode-ovi [mz_mapa] i [mz_prijava].
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', 'mzmp_register_assets' );
add_action( 'admin_enqueue_scripts', 'mzmp_register_assets', 5 );

function mzmp_register_assets() {
	wp_register_style( 'mzmp-leaflet', MZMP_URL . 'assets/leaflet/leaflet.css', array(), '1.9.4' );
	wp_register_script( 'mzmp-leaflet', MZMP_URL . 'assets/leaflet/leaflet.js', array(), '1.9.4', true );
	wp_register_script( 'mzmp-geo', MZMP_URL . 'assets/js/geo.js', array( 'mzmp-leaflet' ), MZMP_VERSION, true );
	wp_register_style( 'mzmp-cluster', MZMP_URL . 'assets/leaflet/MarkerCluster.css', array( 'mzmp-leaflet' ), '1.5.3' );
	wp_register_script( 'mzmp-cluster', MZMP_URL . 'assets/leaflet/leaflet.markercluster.js', array( 'mzmp-leaflet' ), '1.5.3', true );
	wp_register_style( 'mzmp', MZMP_URL . 'assets/css/mzmp.css', array( 'mzmp-leaflet' ), MZMP_VERSION );
	wp_register_script( 'mzmp-mapa', MZMP_URL . 'assets/js/mapa.js', array( 'mzmp-geo', 'mzmp-cluster' ), MZMP_VERSION, true );
	wp_register_script( 'mzmp-forma', MZMP_URL . 'assets/js/forma.js', array( 'mzmp-geo' ), MZMP_VERSION, true );

	wp_localize_script( 'mzmp-geo', 'MZMP_CFG', mzmp_js_config() );
}

function mzmp_js_config() {
	list( $s, $w, $n, $e ) = mzmp_bbox();
	return array(
		'rest'         => esc_url_raw( rest_url( 'mzmp/v1/' ) ),
		'center'       => array( (float) mzmp_opt( 'center_lat' ), (float) mzmp_opt( 'center_lng' ) ),
		'zoom'         => (int) mzmp_opt( 'zoom' ),
		'bbox'         => array( $s, $w, $n, $e ),
		'tiles'        => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
		'attribution'  => '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
		'grad'         => 'Pančevo',
		'mapUrl'       => (string) mzmp_opt( 'map_page_url' ),
		'maxPhotoMb'   => (int) mzmp_opt( 'max_photo_mb' ),
		'privacyUrl'   => (string) mzmp_opt( 'privacy_url' ),
		'rulesUrl'     => (string) mzmp_opt( 'rules_url' ),
		'i18n'         => array(
			'dodajFoto'     => __( '📷 Dodaj svoju fotografiju', 'mz-mapa-problema' ),
			'dodajJos'      => __( 'Dodaj još jednu', 'mz-mapa-problema' ),
			'slikajSada'    => __( 'Slikaj sada', 'mz-mapa-problema' ),
			'izGalerije'    => __( 'Izaberi iz galerije', 'mz-mapa-problema' ),
			'odustani'      => __( 'Odustani', 'mz-mapa-problema' ),
			'posaljiFoto'   => __( 'Pošalji fotografiju', 'mz-mapa-problema' ),
			'pregledFoto'   => __( 'Fotografija koju šaljete', 'mz-mapa-problema' ),
			'pazite'        => __( 'Pazite da se ne vide lica ili tablice.', 'mz-mapa-problema' ),
			/* translators: %1$s: „Politikom privatnosti”, %2$s: „Pravilima objave” */
			'fotoSaglasnost' => __( 'Saglasan/na sam da fotografija bude proverena i javno objavljena, u skladu sa %1$s i %2$s.', 'mz-mapa-problema' ),
			'politikom'     => __( 'Politikom privatnosti', 'mz-mapa-problema' ),
			'pravilima'     => __( 'Pravilima objave', 'mz-mapa-problema' ),
			'trebaSaglasnost' => __( 'Potrebna je saglasnost za objavu fotografije.', 'mz-mapa-problema' ),
			/* translators: %1$s: datum */
			'dodata'        => __( 'Fotografija dodata %1$s', 'mz-mapa-problema' ),
			/* translators: %1$s: redni broj, %2$s: ukupno */
			'fotoOd'        => __( 'Fotografija %1$s od %2$s', 'mz-mapa-problema' ),
			'ucitavanje'    => __( 'Učitavanje prijava…', 'mz-mapa-problema' ),
			'greskaUcit'    => __( 'Prijave trenutno ne mogu da se učitaju.', 'mz-mapa-problema' ),
			'nemaPrijava'   => __( 'Nema prijava za izabrane filtere.', 'mz-mapa-problema' ),
			'nemaRezultata' => __( 'Nijedna prijava ne odgovara pretrazi.', 'mz-mapa-problema' ),
			/* translators: %1$s: broj prijava */
			'sveVidljive'   => __( 'Prikazano: %1$s', 'mz-mapa-problema' ),
			/* translators: %1$s: u delu mape, %2$s: ukupno */
			'uOvomDelu'     => __( 'U ovom delu mape %1$s od %2$s.', 'mz-mapa-problema' ),
			'prikaziSve'    => __( 'Prikaži sve', 'mz-mapa-problema' ),
			'vise'          => __( 'Prikaži ceo opis', 'mz-mapa-problema' ),
			'zatvori'       => __( 'Zatvori', 'mz-mapa-problema' ),
			'detalji'       => __( 'Detalji prijave', 'mz-mapa-problema' ),
			'vidim'         => __( 'I ja vidim ovaj problem', 'mz-mapa-problema' ),
			'potvrdili'     => __( '✓ Potvrdili ste', 'mz-mapa-problema' ),
			/* translators: %1$s: broj ljudi */
			'vidi1'         => __( 'Ovaj problem vidi %1$s osoba', 'mz-mapa-problema' ),
			'vidi2'         => __( 'Ovaj problem vidi %1$s osobe', 'mz-mapa-problema' ),
			'vidi5'         => __( 'Ovaj problem vidi %1$s osoba', 'mz-mapa-problema' ),
			'potvrdaGreska' => __( 'Potvrda nije uspela. Pokušajte ponovo.', 'mz-mapa-problema' ),
			'kopirano'      => __( 'Link je kopiran ✓', 'mz-mapa-problema' ),
			'kopiraj'       => __( 'Kopiraj link ovog prikaza', 'mz-mapa-problema' ),
			'dupNaslov'     => __( 'Možda je ovaj problem već prijavljen', 'mz-mapa-problema' ),
			'dupTekst'      => __( 'U blizini već postoji prijava istog tipa. Ako je to isti problem, umesto nove prijave potvrdite postojeću — tako problem dobija veću težinu.', 'mz-mapa-problema' ),
			'dupDalje'      => __( 'Ako je ovo drugi problem, samo nastavite sa prijavom.', 'mz-mapa-problema' ),
			'naIstomMestu'  => __( 'na istom mestu', 'mz-mapa-problema' ),
			/* translators: %1$s: udaljenost u metrima */
			'udaljeno'      => __( 'oko %1$s m odavde', 'mz-mapa-problema' ),
			'naMapi'        => __( 'Pogledaj na mapi', 'mz-mapa-problema' ),
			'vecPotvrdili'  => __( '✓ Već ste potvrdili', 'mz-mapa-problema' ),
			'hvalaPotvrda'  => __( 'Hvala! Potvrdili ste postojeću prijavu — sada ima veću težinu.', 'mz-mapa-problema' ),
			'postojeca'     => __( 'Već prijavljeno', 'mz-mapa-problema' ),
			'izFotografije' => __( 'Mesto je označeno prema lokaciji iz fotografije. Proverite da li je tačno — oznaku možete prevući.', 'mz-mapa-problema' ),
			/* translators: %1$s: udaljenost u metrima */
			'fotoDrugde'    => __( 'Fotografija je snimljena oko %1$s m od mesta koje ste označili.', 'mz-mapa-problema' ),
			'koristiFoto'   => __( 'Koristi lokaciju iz fotografije', 'mz-mapa-problema' ),
			'fotoBezLokacije' => __( 'Ova fotografija ne sadrži podatke o lokaciji (telefoni i aplikacije za poruke ih često uklanjaju), pa mesto označite na mapi ispod.', 'mz-mapa-problema' ),
			'fotoGeo'       => __( '◎ Sada sam na mestu problema — koristi moju trenutnu lokaciju', 'mz-mapa-problema' ),
			/* translators: %1$s: broj minuta */
			'fotoSveza'     => __( 'Fotografija je snimljena pre %1$s min, ali telefon je iz nje uklonio lokaciju. Ako ste još na tom mestu, koristite trenutnu lokaciju.', 'mz-mapa-problema' ),
			'izTelefona'    => __( 'Mesto je označeno prema lokaciji telefona u trenutku snimanja. Proverite da li je tačno — oznaku možete prevući.', 'mz-mapa-problema' ),
			'fotoVanGrada'  => __( 'Fotografija je snimljena van Pančeva, pa njena lokacija nije preuzeta.', 'mz-mapa-problema' ),
			/* translators: %1$s: broj */
			'jos'           => __( 'Još %1$s — zumirajte mapu da biste videli ostale.', 'mz-mapa-problema' ),
			'prijavljeno'   => __( 'Prijavljeno', 'mz-mapa-problema' ),
			'ukupno1'       => __( 'prijavljen problem', 'mz-mapa-problema' ),
			'ukupno2'       => __( 'prijavljena problema', 'mz-mapa-problema' ),
			'ukupno5'       => __( 'prijavljenih problema', 'mz-mapa-problema' ),
			'napomena'      => __( 'Napomena', 'mz-mapa-problema' ),
			'trazim'        => __( 'Tražim adresu…', 'mz-mapa-problema' ),
			'nijePronadjeno'=> __( 'Adresa nije pronađena. Označite mesto klikom na mapu.', 'mz-mapa-problema' ),
			'izaberiRez'    => __( 'Izaberite tačnu adresu:', 'mz-mapa-problema' ),
			'vanGrada'      => __( 'Ta lokacija je van Pančeva.', 'mz-mapa-problema' ),
			'geoGreska'     => __( 'Lokacija nije dostupna. Dozvolite pristup lokaciji ili označite mesto na mapi.', 'mz-mapa-problema' ),
			'lokacijaOk'    => __( 'Mesto je označeno. Možete pomeriti oznaku ako nije precizna.', 'mz-mapa-problema' ),
			'oznaciNaMapi'  => __( 'Označite mesto problema na mapi.', 'mz-mapa-problema' ),
			'saljem'        => __( 'Šaljem…', 'mz-mapa-problema' ),
			'posalji'       => __( 'Pošalji prijavu', 'mz-mapa-problema' ),
			'greska'        => __( 'Došlo je do greške. Pokušajte ponovo.', 'mz-mapa-problema' ),
			'fotoVelika'    => __( 'Fotografija je prevelika.', 'mz-mapa-problema' ),
			'posaljiS48'    => __( 'Pošalji Sistemu 48', 'mz-mapa-problema' ),
			'novaPrijava'   => __( 'Pošalji još jednu prijavu', 'mz-mapa-problema' ),
			'izaberiTip'    => __( 'Izaberite tip problema.', 'mz-mapa-problema' ),
			'unesiAdresu'   => __( 'Unesite adresu ili opis mesta.', 'mz-mapa-problema' ),
			'opisKratak'    => __( 'Opišite problem u bar 10 znakova.', 'mz-mapa-problema' ),
			'saglasnost'    => __( 'Potrebna je saglasnost za obradu podataka.', 'mz-mapa-problema' ),
		),
	);
}

function mzmp_enqueue_front( $script ) {
	wp_enqueue_style( 'mzmp' );
	wp_enqueue_script( $script );
}

add_shortcode( 'mz_mapa', 'mzmp_shortcode_map' );
function mzmp_shortcode_map( $atts ) {
	$atts = shortcode_atts(
		array(
			'visina'     => '650px',
			'lista'      => 'da',
			'forma_link' => '',
			'tip'        => '',
			'period'     => 'sve',
		),
		$atts,
		'mz_mapa'
	);
	mzmp_enqueue_front( 'mzmp-mapa' );
	wp_enqueue_style( 'mzmp-cluster' );

	$visina = preg_match( '/^\d+(\.\d+)?(px|vh|em|rem)$/', $atts['visina'] ) ? $atts['visina'] : '650px';
	$lista  = 'ne' !== strtolower( $atts['lista'] );
	$link   = mzmp_form_link( $atts['forma_link'] );
	$period = in_array( $atts['period'], array( 'sve', '30', '90', 'godina' ), true ) ? $atts['period'] : 'sve';
	$tip    = implode( ',', array_filter( array_map( 'sanitize_title', explode( ',', $atts['tip'] ) ) ) );

	ob_start();
	?>
	<div class="mzmp mzmp-mapa<?php echo $lista ? ' mzmp-mapa--lista' : ''; ?>" style="--mzmp-visina: <?php echo esc_attr( $visina ); ?>" data-tip="<?php echo esc_attr( $tip ); ?>" data-period="<?php echo esc_attr( $period ); ?>">
		<div class="mzmp-mapa__traka">
			<div class="mzmp-mapa__filteri" role="group" aria-label="<?php esc_attr_e( 'Filter po tipu problema', 'mz-mapa-problema' ); ?>"></div>
			<div class="mzmp-mapa__akcije">
				<div class="mzmp-mapa__levo">
					<select class="mzmp-period" aria-label="<?php esc_attr_e( 'Period', 'mz-mapa-problema' ); ?>">
						<option value="sve"><?php esc_html_e( 'Sve prijave', 'mz-mapa-problema' ); ?></option>
						<option value="30"><?php esc_html_e( 'Poslednjih 30 dana', 'mz-mapa-problema' ); ?></option>
						<option value="90"><?php esc_html_e( 'Poslednja 3 meseca', 'mz-mapa-problema' ); ?></option>
						<option value="godina"><?php esc_html_e( 'Ova godina', 'mz-mapa-problema' ); ?></option>
					</select>
					<span class="mzmp-ukupno" aria-live="polite"></span>
				</div>
				<div class="mzmp-mapa__desno">
					<button type="button" class="mzmp-link mzmp-podeli"><?php esc_html_e( 'Kopiraj link ovog prikaza', 'mz-mapa-problema' ); ?></button>
					<a class="mzmp-dugme" href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Prijavi problem', 'mz-mapa-problema' ); ?></a>
				</div>
			</div>
		</div>
		<div class="mzmp-mapa__telo">
			<div class="mzmp-mapa__karta" role="region" aria-label="<?php esc_attr_e( 'Mapa prijavljenih problema', 'mz-mapa-problema' ); ?>"></div>
			<?php if ( $lista ) : ?>
				<div class="mzmp-mapa__lista">
					<div class="mzmp-lista-zaglavlje">
						<input type="search" class="mzmp-pretraga" placeholder="<?php esc_attr_e( 'Pretraži po ulici ili opisu…', 'mz-mapa-problema' ); ?>" aria-label="<?php esc_attr_e( 'Pretraga prijava', 'mz-mapa-problema' ); ?>">
						<div class="mzmp-lista-red">
							<p class="mzmp-lista-status" aria-live="polite"><?php esc_html_e( 'Učitavanje prijava…', 'mz-mapa-problema' ); ?></p>
							<select class="mzmp-sort" aria-label="<?php esc_attr_e( 'Redosled', 'mz-mapa-problema' ); ?>">
								<option value="nove"><?php esc_html_e( 'Najnovije', 'mz-mapa-problema' ); ?></option>
								<option value="potvrde"><?php esc_html_e( 'Po potvrdama', 'mz-mapa-problema' ); ?></option>
							</select>
						</div>
					</div>
					<div class="mzmp-lista-stavke"></div>
				</div>
			<?php endif; ?>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Kuda vodi dugme „Prijavi problem”:
 * 1) atribut forma_link, 2) podešavanje, 3) ista stranica ako sadrži formu,
 * 4) automatski pronađena objavljena stranica sa [mz_prijava].
 */
function mzmp_form_link( $attr = '' ) {
	if ( $attr ) {
		return $attr;
	}
	$opt = mzmp_opt( 'form_page_url' );
	if ( $opt ) {
		return $opt;
	}
	$current = get_post();
	if ( $current && has_shortcode( $current->post_content, 'mz_prijava' ) ) {
		return '#mzmp-forma';
	}
	$id = get_transient( 'mzmp_form_page' );
	if ( false === $id ) {
		$id = 0;
		$pages = get_posts(
			array(
				'post_type'      => array( 'page', 'post' ),
				'post_status'    => 'publish',
				's'              => '[mz_prijava',
				'posts_per_page' => 20,
				'fields'         => 'ids',
			)
		);
		// Prednost ima stranica koja ima samo formu (bez mape).
		foreach ( $pages as $pid ) {
			$c = get_post_field( 'post_content', $pid );
			if ( has_shortcode( $c, 'mz_prijava' ) ) {
				if ( ! $id ) {
					$id = (int) $pid;
				}
				if ( ! has_shortcode( $c, 'mz_mapa' ) ) {
					$id = (int) $pid;
					break;
				}
			}
		}
		set_transient( 'mzmp_form_page', $id, DAY_IN_SECONDS );
	}
	return $id ? get_permalink( $id ) : '#mzmp-forma';
}

add_action( 'save_post', 'mzmp_forget_form_page' );
function mzmp_forget_form_page() {
	delete_transient( 'mzmp_form_page' );
}

add_shortcode( 'mz_prijava', 'mzmp_shortcode_form' );
function mzmp_shortcode_form() {
	mzmp_enqueue_front( 'mzmp-forma' );
	$types   = mzmp_get_types();
	$privacy = mzmp_opt( 'privacy_url' );
	$rules   = mzmp_opt( 'rules_url' );
	$notice  = trim( mzmp_form_notice() );
	$link    = function ( $url, $text ) {
		return $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>' : esc_html( $text );
	};
	$max_mb  = (int) mzmp_opt( 'max_photo_mb' );

	ob_start();
	?>
	<div class="mzmp mzmp-forma" id="mzmp-forma">
		<?php if ( $notice ) : ?>
			<div class="mzmp-hitno" role="note"><?php echo nl2br( esc_html( $notice ) ); ?></div>
		<?php endif; ?>
		<form class="mzmp-forma__form" novalidate enctype="multipart/form-data">
			<div class="mzmp-polje">
				<label for="mzmp-foto"><?php esc_html_e( 'Fotografija (nije obavezno)', 'mz-mapa-problema' ); ?></label>
				<div class="mzmp-slikaj-red" hidden>
					<button type="button" class="mzmp-dugme mzmp-slikaj"><?php esc_html_e( '📷 Slikaj problem sada', 'mz-mapa-problema' ); ?></button>
					<span class="mzmp-pomoc"><?php esc_html_e( 'mesto na mapi se označava samo', 'mz-mapa-problema' ); ?></span>
					<input type="file" class="mzmp-kamera" accept="image/*" capture="environment" tabindex="-1" aria-hidden="true">
					<span class="mzmp-pomoc mzmp-slikaj-ili"><?php esc_html_e( 'ili izaberite postojeću fotografiju:', 'mz-mapa-problema' ); ?></span>
				</div>
				<input type="file" id="mzmp-foto" name="foto" accept="image/jpeg,image/png,image/webp">
				<p class="mzmp-pomoc">
					<?php
					echo esc_html( sprintf( __( 'JPG, PNG ili WEBP. Velike fotografije se pre slanja automatski smanjuju. Fotografija će biti javno prikazana — pazite da se na njoj ne vide lica ili tablice.', 'mz-mapa-problema' ) ) );
					?>
				</p>
				<div class="mzmp-foto-lokacija" hidden></div>
				<p class="mzmp-greska" data-za="foto"></p>
			</div>
			<div class="mzmp-polje">
				<label for="mzmp-tip"><?php esc_html_e( 'Tip problema', 'mz-mapa-problema' ); ?> <span class="mzmp-obavezno" aria-hidden="true">*</span></label>
				<select id="mzmp-tip" name="tip" required>
					<option value=""><?php esc_html_e( '— izaberite —', 'mz-mapa-problema' ); ?></option>
					<?php foreach ( $types as $t ) : ?>
						<option value="<?php echo esc_attr( $t['id'] ); ?>"><?php echo esc_html( $t['naziv'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="mzmp-greska" data-za="tip"></p>
			</div>

			<div class="mzmp-polje">
				<label for="mzmp-adresa"><?php esc_html_e( 'Adresa ili opis mesta', 'mz-mapa-problema' ); ?> <span class="mzmp-obavezno" aria-hidden="true">*</span></label>
				<div class="mzmp-red">
					<input type="text" id="mzmp-adresa" name="adresa" maxlength="200" required placeholder="<?php esc_attr_e( 'npr. Njegoševa 12, ili ugao Vojvode Radomira Putnika i Svetog Save', 'mz-mapa-problema' ); ?>" autocomplete="street-address">
					<button type="button" class="mzmp-dugme mzmp-dugme--sek mzmp-trazi"><?php esc_html_e( 'Pronađi na mapi', 'mz-mapa-problema' ); ?></button>
				</div>
				<div class="mzmp-rezultati" hidden></div>
				<p class="mzmp-greska" data-za="adresa"></p>
			</div>

			<div class="mzmp-polje">
				<div class="mzmp-red mzmp-red--razmak">
					<span class="mzmp-labela"><?php esc_html_e( 'Tačno mesto na mapi', 'mz-mapa-problema' ); ?> <span class="mzmp-obavezno" aria-hidden="true">*</span></span>
					<button type="button" class="mzmp-link mzmp-moja-lokacija"><?php esc_html_e( '◎ Koristi moju trenutnu lokaciju', 'mz-mapa-problema' ); ?></button>
				</div>
				<div class="mzmp-forma__karta" aria-label="<?php esc_attr_e( 'Kliknite na mapu da označite mesto problema', 'mz-mapa-problema' ); ?>"></div>
				<p class="mzmp-pomoc mzmp-lokacija-status"><?php esc_html_e( 'Kliknite na mapu da označite mesto. Oznaku možete prevući.', 'mz-mapa-problema' ); ?></p>
				<input type="hidden" name="lat">
				<input type="hidden" name="lng">
				<p class="mzmp-greska" data-za="lokacija"></p>
			</div>

			<div class="mzmp-duplikati" aria-live="polite" hidden></div>

			<div class="mzmp-polje">
				<label for="mzmp-opis"><?php esc_html_e( 'Opis problema', 'mz-mapa-problema' ); ?> <span class="mzmp-obavezno" aria-hidden="true">*</span></label>
				<textarea id="mzmp-opis" name="opis" rows="5" minlength="10" maxlength="2000" required placeholder="<?php esc_attr_e( 'Šta je problem, koliko je opasan, od kada postoji…', 'mz-mapa-problema' ); ?>"></textarea>
				<p class="mzmp-greska" data-za="opis"></p>
			</div>


			<fieldset class="mzmp-privatno">
				<legend><?php esc_html_e( 'Vaši podaci (nije obavezno, ne objavljuju se)', 'mz-mapa-problema' ); ?></legend>
				<div class="mzmp-dve-kolone">
					<div class="mzmp-polje">
						<label for="mzmp-ime"><?php esc_html_e( 'Ime', 'mz-mapa-problema' ); ?></label>
						<input type="text" id="mzmp-ime" name="ime" maxlength="100" autocomplete="name">
						<p class="mzmp-greska" data-za="ime"></p>
					</div>
					<div class="mzmp-polje">
						<label for="mzmp-kontakt"><?php esc_html_e( 'Mejl ili telefon', 'mz-mapa-problema' ); ?></label>
						<input type="text" id="mzmp-kontakt" name="kontakt" maxlength="150" autocomplete="email">
						<p class="mzmp-greska" data-za="kontakt"></p>
					</div>
				</div>
				<label class="mzmp-cek">
					<input type="checkbox" name="obavesti" value="1">
					<span><?php esc_html_e( 'Obavestite me mejlom kada prijava bude objavljena na mapi.', 'mz-mapa-problema' ); ?></span>
				</label>
			</fieldset>

			<label class="mzmp-cek">
				<input type="checkbox" name="saglasnost" value="1" required>
				<span>
					<?php
					if ( $privacy || $rules ) {
						printf(
							/* translators: %1$s: link „Politikom privatnosti”, %2$s: link „Pravilima objave” */
							esc_html__( 'Saglasan/na sam da podaci iz ove prijave budu obrađeni radi provere i objave na mapi, u skladu sa %1$s i %2$s. Lokacija, opis i fotografija biće javni; ime i kontakt ne.', 'mz-mapa-problema' ),
							$link( $privacy, __( 'Politikom privatnosti', 'mz-mapa-problema' ) ), // phpcs:ignore WordPress.Security.EscapeOutput
							$link( $rules, __( 'Pravilima objave', 'mz-mapa-problema' ) ) // phpcs:ignore WordPress.Security.EscapeOutput
						);
					} else {
						esc_html_e( 'Saglasan/na sam da podaci iz ove prijave budu obrađeni radi provere i objave na mapi. Lokacija, opis i fotografija biće javni; ime i kontakt ne.', 'mz-mapa-problema' );
					}
					?>
					<span class="mzmp-obavezno" aria-hidden="true">*</span>
				</span>
			</label>
			<p class="mzmp-greska" data-za="saglasnost"></p>

			<div class="mzmp-zamka" aria-hidden="true">
				<label><?php esc_html_e( 'Ne popunjavajte ovo polje', 'mz-mapa-problema' ); ?> <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
			</div>

			<div class="mzmp-poruka" role="status" aria-live="polite" hidden></div>

			<button type="submit" class="mzmp-dugme mzmp-posalji"><?php esc_html_e( 'Pošalji prijavu', 'mz-mapa-problema' ); ?></button>
			<p class="mzmp-pomoc"><?php esc_html_e( 'Prijava se pojavljuje na mapi tek kada je administrator proveri.', 'mz-mapa-problema' ); ?></p>
		</form>
		<div class="mzmp-uspeh" hidden>
			<p class="mzmp-uspeh__tekst"></p>
			<form class="mzmp-s48" novalidate hidden>
				<p class="mzmp-s48__naslov"><?php esc_html_e( 'Pošaljite prijavu i gradu', 'mz-mapa-problema' ); ?></p>
				<p><?php esc_html_e( 'Sistem 48 je gradska služba za komunalne probleme. Jednim klikom im šaljemo tip, adresu, opis i fotografiju iz vaše prijave.', 'mz-mapa-problema' ); ?></p>
				<div class="mzmp-dve-kolone">
					<div class="mzmp-polje">
						<label for="mzmp-s48-ime"><?php esc_html_e( 'Ime (nije obavezno)', 'mz-mapa-problema' ); ?></label>
						<input type="text" id="mzmp-s48-ime" name="ime" maxlength="100" autocomplete="name">
					</div>
					<div class="mzmp-polje">
						<label for="mzmp-s48-kontakt"><?php esc_html_e( 'Mejl ili telefon za odgovor', 'mz-mapa-problema' ); ?></label>
						<input type="text" id="mzmp-s48-kontakt" name="kontakt" maxlength="150" autocomplete="email">
					</div>
				</div>
				<p class="mzmp-pomoc"><?php esc_html_e( 'Ime i kontakt koje ovde ostavite šaljemo gradu, da bi mogao da vam odgovori. Ako to ne želite, obrišite ih.', 'mz-mapa-problema' ); ?></p>
				<button type="submit" class="mzmp-dugme mzmp-s48__posalji"><?php esc_html_e( 'Pošalji Sistemu 48', 'mz-mapa-problema' ); ?></button>
				<p class="mzmp-greska" role="alert"></p>
			</form>
			<p class="mzmp-s48-hvala" role="status" hidden></p>
			<button type="button" class="mzmp-dugme mzmp-dugme--sek mzmp-jos"><?php esc_html_e( 'Pošalji još jednu prijavu', 'mz-mapa-problema' ); ?></button>
		</div>
	</div>
	<?php
	return ob_get_clean();
}
