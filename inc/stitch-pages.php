<?php
/**
 * Content pages in the Stitch shell: generic WP-editor pages (Đổi trả, Vận chuyển…),
 * Giới thiệu, Liên hệ (form + map) and the Yêu thích (wishlist) page.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Which Stitch page template a WordPress page uses. */
function nexxi_kids_page_kind( $post = null ) {
	$post = get_post( $post );
	if ( ! $post ) { return 'page'; }
	$map = array( 'lien-he' => 'contact', 'gioi-thieu' => 'about', 'yeu-thich' => 'wishlist' );
	return isset( $map[ $post->post_name ] ) ? $map[ $post->post_name ] : 'page';
}

/** Shared wrapper: breadcrumb, eyebrow, title and the page body. */
function nexxi_kids_page_shell( $title, $eyebrow, $body, $intro = '' ) {
	$crumbs = '<nav aria-label="Breadcrumb" class="flex items-center gap-space-xs font-label-sm text-label-sm text-on-surface-variant mb-space-md flex-wrap"><a class="hover:text-secondary transition-colors flex items-center gap-1" href="' . esc_url( home_url( '/' ) ) . '"><span class="material-symbols-outlined text-[16px]">home</span> Trang Chủ</a><span class="text-outline-variant font-body-sm">/</span><span class="text-primary font-bold bg-surface-container-high px-space-sm py-0.5 rounded-full">' . esc_html( $title ) . '</span></nav>';
	$head = '<div data-nx="page-hero" class="mb-space-lg max-w-3xl"><span class="font-label-sm text-label-sm text-secondary bg-secondary-fixed px-space-md py-1 rounded-full uppercase">' . esc_html( $eyebrow ) . '</span><h1 class="font-display-lg text-display-lg-mobile md:text-display-lg text-primary tracking-tight mt-space-sm">' . esc_html( $title ) . '</h1>' . ( $intro ? '<p class="font-body-lg text-body-lg text-on-surface-variant mt-space-xs">' . esc_html( $intro ) . '</p>' : '' ) . '</div>';
	return '<main class="w-full pt-28 md:pt-36 bg-background min-h-screen"><div class="w-full max-w-[1440px] mx-auto px-margin-mobile md:px-margin py-space-lg">' . $crumbs . $head . $body . '</div></main>';
}

/** Rendered editor content of the current page. */
function nexxi_kids_page_content( $post ) {
	$raw     = (string) get_post_field( 'post_content', $post );
	$content = apply_filters( 'the_content', $raw ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	return trim( wp_strip_all_tags( $content ) ) ? '<div class="bg-surface-container-lowest rounded-xl p-space-lg md:p-space-xl shadow-[0_8px_24px_-4px_rgba(27,42,89,0.05)] nexxi-prose">' . $content . '</div>' : '';
}

/** Redirect standard English/Vietnamese legal URL aliases & guarantee zero-404 rendering for compliance pages. */
function nexxi_kids_legal_route_guard() {
	if ( is_admin() || ! is_404() ) {
		return;
	}
	$req_path = isset( $_SERVER['REQUEST_URI'] ) ? trim( (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ), '/' ) : '';
	if ( 'chinh-sach-cookie' === $req_path ) {
		wp_safe_redirect( home_url( '/chinh-sach-bao-mat/#cookie' ), 301 );
		exit;
	}
	$aliases  = array(
		'privacy-policy'            => 'chinh-sach-bao-mat',
		'privacy'                   => 'chinh-sach-bao-mat',
		'chinh-sach-quyen-rieng-tu' => 'chinh-sach-bao-mat',
		'terms-of-service'          => 'dieu-khoan-su-dung',
		'terms-and-conditions'      => 'dieu-khoan-su-dung',
		'terms'                     => 'dieu-khoan-su-dung',
		'dieu-khoan-dich-vu'        => 'dieu-khoan-su-dung',
		'quy-che-hoat-dong'         => 'dieu-khoan-su-dung',
	);
	if ( isset( $aliases[ $req_path ] ) ) {
		wp_safe_redirect( home_url( '/' . $aliases[ $req_path ] . '/' ), 301 );
		exit;
	}
	if ( in_array( $req_path, array( 'chinh-sach-bao-mat', 'dieu-khoan-su-dung' ), true ) && function_exists( 'nexxi_kids_default_pages' ) ) {
		$defs = nexxi_kids_default_pages();
		if ( isset( $defs[ $req_path ] ) ) {
			if ( function_exists( 'nexxi_kids_ensure_pages' ) ) {
				nexxi_kids_ensure_pages();
				flush_rewrite_rules( false );
			}
			global $wp_query;
			if ( $wp_query ) {
				$wp_query->is_404 = false;
			}
			status_header( 200 );
			$GLOBALS['nexxi_virtual_legal_slug'] = $req_path;
		}
	}
}
add_action( 'template_redirect', 'nexxi_kids_legal_route_guard', 1 );

/** Also filter <title> when rendering a virtual legal page before rewrite cache refreshes. */
add_filter( 'pre_get_document_title', static function ( $title ) {
	if ( ! empty( $GLOBALS['nexxi_virtual_legal_slug'] ) && function_exists( 'nexxi_kids_default_pages' ) ) {
		$defs = nexxi_kids_default_pages();
		$slug = $GLOBALS['nexxi_virtual_legal_slug'];
		if ( isset( $defs[ $slug ]['title'] ) ) {
			return $defs[ $slug ]['title'] . ' - ' . get_bloginfo( 'name' );
		}
	}
	return $title;
}, 99 );

/** Main element for a page screen. */
function nexxi_kids_page_main( $post = null ) {
	if ( ! empty( $GLOBALS['nexxi_virtual_legal_slug'] ) && function_exists( 'nexxi_kids_default_pages' ) ) {
		$defs = nexxi_kids_default_pages();
		$slug = $GLOBALS['nexxi_virtual_legal_slug'];
		if ( isset( $defs[ $slug ] ) ) {
			$v_body = '<div class="bg-surface-container-lowest rounded-xl p-space-lg md:p-space-xl shadow-[0_8px_24px_-4px_rgba(27,42,89,0.05)] nexxi-prose">' . apply_filters( 'the_content', $defs[ $slug ]['content'] ) . '</div>'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			return nexxi_kids_page_shell( $defs[ $slug ]['title'], 'Chính Sách & Pháp Lý NEXXI', $v_body, 'Dành cho phụ huynh, người giám hộ hợp pháp và đối tác kinh doanh từ đủ 18 tuổi trở lên.' );
		}
	}
	if ( is_404() ) {
		return nexxi_kids_page_shell( 'Không tìm thấy trang', 'Lỗi 404', nexxi_kids_empty_state( 'Trang mẹ tìm không tồn tại', 'Đường dẫn có thể đã thay đổi hoặc trang đã bị gỡ. Mẹ quay lại cửa hàng để xem những mẫu thiết kế mới nhé.', 'Về cửa hàng', nexxi_kids_shop_url() ) );
	}
	$post = get_post( $post );
	if ( ! $post ) { return ''; }
	$kind = nexxi_kids_page_kind( $post );
	$title = get_the_title( $post );
	if ( 'doi-tra' === $post->post_name && ( false !== stripos( $title, '30' ) || false !== stripos( $title, 'bảo hành' ) ) ) {
		$title = 'Chính Sách Đổi Hàng 15 Ngày';
	}
	$excerpt = has_excerpt( $post ) ? get_the_excerpt( $post ) : '';
	switch ( $kind ) {
		case 'contact':
			return nexxi_kids_page_shell( $title, 'Luôn lắng nghe mẹ', nexxi_kids_contact_body( $post ), $excerpt ? $excerpt : 'NEXXI luôn sẵn sàng tư vấn size, đơn hàng và đổi trả cho mẹ.' );
		case 'about':
			return nexxi_kids_about_main( $post );
		case 'wishlist':
			return nexxi_kids_page_shell( $title, 'Tủ đồ mơ ước của bé', nexxi_kids_wishlist_body( $post ), $excerpt ? $excerpt : 'Những mẫu mẹ đã thả tim – lưu lại để chọn size và đặt hàng bất cứ lúc nào.' );
	}
	$body    = nexxi_kids_page_content( $post );
	$is_pol  = in_array( $post->post_name, array( 'chinh-sach-bao-mat', 'dieu-khoan-su-dung', 'doi-tra', 'van-chuyen' ), true );
	$eyebrow = $is_pol ? 'Chính Sách & Pháp Lý NEXXI' : 'NEXXI';
	if ( ! $excerpt && in_array( $post->post_name, array( 'chinh-sach-bao-mat', 'dieu-khoan-su-dung' ), true ) ) {
		$excerpt = 'Áp dụng cho khách hàng là phụ huynh, người giám hộ hợp pháp và đối tác kinh doanh từ đủ 18 tuổi trở lên trên https://nexxi.vn.';
	}
	return nexxi_kids_page_shell( $title, $eyebrow, $body ? $body : nexxi_kids_empty_state( 'Nội dung đang được cập nhật', 'NEXXI sẽ sớm bổ sung thông tin cho trang này.', 'Về trang chủ', home_url( '/' ) ), $excerpt );
}

/** Stitch-designed About page (/gioi-thieu/): "NEXXI – Phong cách khác, giá trị khác". */
function nexxi_kids_about_main( $post = null ) {
	$shop_url    = nexxi_kids_shop_url();
	$contact_url = nexxi_kids_page_url( 'lien-he' );
	$pillars     = array(
		array(
			'icon'  => 'directions_run',
			'badge' => '01 • Sự dễ chịu hằng ngày',
			'title' => 'Thoải mái trong từng chuyển động',
			'desc'  => 'NEXXI chú trọng lựa chọn chất liệu mềm mại và thiết kế dễ mặc, hướng đến sự dễ chịu trong sinh hoạt hằng ngày. Mỗi bộ trang phục cần tạo không gian để bé vận động và vui chơi tự nhiên.',
		),
		array(
			'icon'  => 'auto_awesome',
			'badge' => '02 • Cảm hứng Hàn Quốc',
			'title' => 'Phong cách có nét riêng',
			'desc'  => 'Lấy cảm hứng từ thời trang Hàn Quốc, NEXXI kết hợp phom dáng tối giản với những điểm nhấn đáng yêu, năng động. Các thiết kế hướng đến vẻ ngoài chỉn chu nhưng vẫn giữ được sự hồn nhiên đúng lứa tuổi.',
		),
		array(
			'icon'  => 'checkroom',
			'badge' => '03 • Bé trai & Bé gái (12–45 kg)',
			'title' => 'Đa dạng để ba mẹ dễ lựa chọn',
			'desc'  => 'Từ quần áo, đầm váy đến áo khoác và chân váy, NEXXI mang đến nhiều lựa chọn cho bé trai và bé gái. Dải sản phẩm có kích cỡ dành cho bé từ 12–45 kg, giúp ba mẹ tìm trang phục theo từng giai đoạn phát triển và nhu cầu sử dụng.',
		),
		array(
			'icon'  => 'favorite',
			'badge' => '04 • Chăm chút & Thiết thực',
			'title' => 'Giá trị phù hợp với gia đình Việt',
			'desc'  => 'Chúng tôi hướng đến mức giá phải chăng, đi cùng sự chăm chút về thiết kế và chất lượng, để ba mẹ có thêm lựa chọn khi xây dựng tủ đồ cho con.',
		),
	);

	ob_start(); ?>
<main class="w-full pt-28 md:pt-36 bg-background min-h-screen">
<div class="w-full max-w-[1440px] mx-auto px-margin-mobile md:px-margin py-space-lg space-y-space-xl">

	<!-- Breadcrumb -->
	<nav aria-label="Breadcrumb" class="flex items-center gap-space-xs font-label-sm text-label-sm text-on-surface-variant flex-wrap">
		<a class="hover:text-secondary transition-colors flex items-center gap-1" href="<?php echo esc_url( home_url( '/' ) ); ?>">
			<span class="material-symbols-outlined text-[16px]">home</span> Trang Chủ
		</a>
		<span class="text-outline-variant font-body-sm">/</span>
		<span class="text-primary font-bold bg-surface-container-high px-space-sm py-0.5 rounded-full">Giới Thiệu NEXXI</span>
	</nav>

	<!-- SECTION 1: HERO GIỚI THIỆU -->
	<section data-nx="page-hero" class="relative rounded-3xl bg-surface-container-lowest p-space-lg md:p-space-xl shadow-[0_12px_36px_-6px_rgba(27,42,89,0.06)] overflow-hidden">
		<div class="absolute -top-16 -right-16 w-80 h-80 rounded-full bg-secondary-fixed/40 blur-3xl pointer-events-none"></div>
		<div class="absolute -bottom-16 -left-16 w-72 h-72 rounded-full bg-tertiary-fixed/40 blur-3xl pointer-events-none"></div>

		<div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-space-lg items-center">
			<div class="lg:col-span-7 flex flex-col items-start gap-space-md">
				<div class="inline-flex items-center gap-2 px-space-md py-1.5 rounded-full bg-secondary-fixed text-on-secondary-fixed shadow-sm">
					<span class="material-symbols-outlined text-[18px] text-secondary">verified</span>
					<span class="font-label-sm text-label-sm uppercase tracking-wider font-bold">Thương Hiệu Thời Trang Trẻ Em Việt Nam</span>
				</div>

				<h1 class="font-display-lg text-display-lg-mobile md:text-display-lg text-primary leading-tight tracking-tight">
					NEXXI – <span class="text-secondary">Phong cách khác, giá trị khác</span>
				</h1>

				<blockquote class="border-l-4 border-secondary-container bg-surface-container-low px-space-md py-3 rounded-r-2xl font-title-md text-title-md text-primary font-bold">
					“Một bộ trang phục đẹp để bé tự tin. Một lựa chọn chu đáo để ba mẹ an tâm.”
				</blockquote>

				<div class="space-y-3 font-body-lg text-body-lg text-on-surface-variant leading-relaxed">
					<p>
						<strong class="text-primary">NEXXI</strong> là thương hiệu thời trang trẻ em nội địa Việt Nam, mang cảm hứng Hàn Quốc vào những thiết kế dành cho bé trai và bé gái. Chúng tôi hướng đến sự hài hòa giữa vẻ ngoài đáng yêu, tính ứng dụng và mức giá phù hợp với gia đình Việt.
					</p>
					<p>
						Với NEXXI, trang phục cần đẹp khi nhìn và thoải mái khi mặc, để bé tự nhiên vui chơi, khám phá và thể hiện nét riêng mỗi ngày.
					</p>
				</div>

				<div class="flex flex-wrap items-center gap-space-sm pt-2">
					<div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-surface-container-low text-primary font-label-md text-label-md">
						<span class="material-symbols-outlined text-secondary text-[18px]">palette</span>
						<span>Cảm hứng Hàn Quốc</span>
					</div>
					<div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-surface-container-low text-primary font-label-md text-label-md">
						<span class="material-symbols-outlined text-secondary text-[18px]">straighten</span>
						<span>Kích cỡ 12–45 kg</span>
					</div>
					<div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-surface-container-low text-primary font-label-md text-label-md">
						<span class="material-symbols-outlined text-secondary text-[18px]">local_shipping</span>
						<span>Bán lẻ &amp; Bán sỉ toàn quốc</span>
					</div>
				</div>
			</div>

			<div class="lg:col-span-5 relative flex justify-center">
				<div class="relative w-full max-w-md aspect-[4/5] rounded-[2.5rem] p-3 bg-gradient-to-tr from-secondary-fixed via-surface-container-lowest to-tertiary-fixed shadow-xl">
					<div class="w-full h-full rounded-[2rem] overflow-hidden bg-surface-container relative">
						<img class="w-full h-full object-cover object-center" src="{{STITCH_ASSET}}/images/stitch-057.jpg" alt="NEXXI – Phong cách khác, giá trị khác">
						<div class="absolute inset-0 bg-gradient-to-t from-primary/50 via-transparent to-transparent"></div>
						<div class="absolute bottom-5 left-5 right-5 text-on-primary">
							<span class="px-3 py-1 rounded-full bg-surface-container-lowest/90 text-primary font-label-sm text-label-sm font-bold">NEXXI Kids Fashion</span>
							<p class="font-title-md text-title-md font-bold mt-1.5 drop-shadow-sm">Đẹp khi nhìn • Thoải mái khi mặc</p>
						</div>
					</div>
				</div>
			</div>
		</div>
	</section>

	<!-- SECTION 2: CÂU CHUYỆN CỦA NEXXI -->
	<section class="grid grid-cols-1 lg:grid-cols-12 gap-space-lg items-center bg-surface-container-low rounded-3xl p-space-lg md:p-space-xl">
		<div class="lg:col-span-5 grid grid-cols-2 gap-space-sm">
			<div class="rounded-2xl overflow-hidden aspect-[3/4] shadow-md">
				<img class="w-full h-full object-cover" src="{{STITCH_ASSET}}/images/stitch-001.jpg" alt="Câu chuyện của NEXXI">
			</div>
			<div class="rounded-2xl overflow-hidden aspect-[3/4] shadow-md mt-6">
				<img class="w-full h-full object-cover" src="{{STITCH_ASSET}}/images/stitch-068.jpg" alt="Thiết kế NEXXI cho bé">
			</div>
		</div>

		<div class="lg:col-span-7 space-y-space-md">
			<div class="inline-flex items-center gap-1.5 px-space-md py-1 rounded-full bg-secondary-fixed text-on-secondary-fixed font-label-sm text-label-sm uppercase font-bold">
				<span class="material-symbols-outlined text-[16px] text-secondary">menu_book</span>
				<span>Hành trình &amp; Tinh thần thương hiệu</span>
			</div>
			<h2 class="font-headline-lg text-headline-lg-mobile md:text-headline-lg text-primary">Câu chuyện của NEXXI</h2>
			<div class="space-y-3.5 font-body-lg text-body-lg text-on-surface-variant leading-relaxed">
				<p>
					Trẻ em có cách cảm nhận thế giới rất riêng. Một ngày đi học, một buổi dạo phố hay một chuyến đi cùng gia đình đều có thể trở thành kỷ niệm đáng nhớ. <strong class="text-primary">NEXXI</strong> mong muốn đồng hành trong những khoảnh khắc ấy bằng các thiết kế dễ mặc, dễ phối và gần gũi với cuộc sống của bé.
				</p>
				<p>
					Mang tinh thần <strong class="text-secondary">“Phong cách khác, giá trị khác”</strong>, chúng tôi xây dựng dấu ấn từ sự chỉn chu trong từng lựa chọn: chất liệu mềm mại, phom dáng gọn gàng, chi tiết vừa đủ và phong cách Hàn Quốc đáng yêu, năng động.
				</p>
				<p>
					Giá trị của một bộ trang phục còn nằm ở cảm giác bé muốn mặc thêm lần nữa, sự thuận tiện khi ba mẹ phối đồ và niềm vui khi tìm được món đồ phù hợp với con.
				</p>
			</div>
		</div>
	</section>

	<!-- SECTION 3: NHỮNG ĐIỀU NEXXI CHÚ TRỌNG -->
	<section class="py-space-sm">
		<div class="text-center max-w-2xl mx-auto mb-space-lg">
			<div class="inline-flex items-center gap-1.5 px-space-md py-1 rounded-full bg-tertiary-fixed text-on-tertiary-fixed font-label-sm text-label-sm uppercase font-bold mb-2">
				<span class="material-symbols-outlined text-[16px]">stars</span>
				<span>Giá trị cốt lõi</span>
			</div>
			<h2 class="font-headline-lg text-headline-lg-mobile md:text-headline-lg text-primary">Những điều NEXXI chú trọng</h2>
			<p class="font-body-md text-body-md text-on-surface-variant mt-1">Sự chỉn chu trong từng đường kim mũi chỉ để mang lại trải nghiệm trọn vẹn cho cả bé và ba mẹ.</p>
		</div>

		<div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
			<?php foreach ( $pillars as $p ) : ?>
			<div class="bg-surface-container-lowest rounded-3xl p-space-lg shadow-[0_8px_24px_-4px_rgba(27,42,89,0.05)] border border-outline-variant/15 hover:shadow-xl hover:-translate-y-1 transition-all duration-300 flex flex-col gap-space-sm">
				<div class="flex items-center justify-between gap-2">
					<div class="w-12 h-12 rounded-2xl bg-secondary-fixed text-secondary flex items-center justify-center shrink-0">
						<span class="material-symbols-outlined text-[26px]"><?php echo esc_html( $p['icon'] ); ?></span>
					</div>
					<span class="px-3 py-1 rounded-full bg-surface-container-low text-outline font-label-sm text-label-sm uppercase"><?php echo esc_html( $p['badge'] ); ?></span>
				</div>
				<h3 class="font-headline-sm text-headline-sm text-primary font-bold mt-1"><?php echo esc_html( $p['title'] ); ?></h3>
				<p class="font-body-md text-body-md text-on-surface-variant leading-relaxed m-0"><?php echo esc_html( $p['desc'] ); ?></p>
			</div>
			<?php endforeach; ?>
		</div>
	</section>

	<!-- SECTION 4: ĐỒNG HÀNH CÙNG KHÁCH HÀNG VÀ ĐỐI TÁC (NEXXI CLUB) -->
	<section id="nexxi-club" class="bg-surface-container-lowest rounded-3xl p-space-lg md:p-space-xl shadow-[0_8px_24px_-4px_rgba(27,42,89,0.05)] scroll-mt-28">
		<div class="max-w-3xl mb-space-lg">
			<span class="font-label-sm text-label-sm text-secondary bg-secondary-fixed px-space-md py-1 rounded-full uppercase font-bold">Bán lẻ &amp; Bán sỉ toàn quốc</span>
			<h2 class="font-headline-lg text-headline-lg-mobile md:text-headline-lg text-primary mt-space-xs">Đồng hành cùng khách hàng và đối tác</h2>
			<p class="font-title-md text-title-md text-secondary font-bold mt-1">NEXXI cung cấp sản phẩm bán lẻ và bán sỉ trên toàn quốc.</p>
		</div>

		<div class="grid grid-cols-1 md:grid-cols-2 gap-space-md mb-space-md">
			<div class="bg-surface-container-low rounded-2xl p-space-lg flex items-start gap-space-md">
				<div class="w-11 h-11 rounded-full bg-primary text-on-primary flex items-center justify-center shrink-0 mt-0.5">
					<span class="material-symbols-outlined text-[22px]">volunteer_activism</span>
				</div>
				<div>
					<h3 class="font-title-md text-title-md text-primary font-bold mb-1">Với khách hàng</h3>
					<p class="font-body-md text-body-md text-on-surface-variant leading-relaxed m-0">
						Chúng tôi chú trọng sự rõ ràng trong thông tin sản phẩm và hỗ trợ lựa chọn trang phục phù hợp.
					</p>
				</div>
			</div>

			<div class="bg-surface-container-low rounded-2xl p-space-lg flex items-start gap-space-md">
				<div class="w-11 h-11 rounded-full bg-secondary text-on-secondary flex items-center justify-center shrink-0 mt-0.5">
					<span class="material-symbols-outlined text-[22px]">handshake</span>
				</div>
				<div>
					<h3 class="font-title-md text-title-md text-primary font-bold mb-1">Với đối tác</h3>
					<p class="font-body-md text-body-md text-on-surface-variant leading-relaxed m-0">
						NEXXI đề cao uy tín, trách nhiệm và sự tin cậy trong quá trình hợp tác.
					</p>
				</div>
			</div>
		</div>

		<div class="bg-tertiary-fixed/40 rounded-2xl px-space-lg py-space-md flex items-center gap-space-sm text-primary font-label-lg text-label-lg">
			<span class="material-symbols-outlined text-secondary text-[22px] shrink-0">verified_user</span>
			<span>Chúng tôi tin rằng mối quan hệ lâu dài được xây dựng từ sự chỉn chu trong sản phẩm và cách phục vụ mỗi ngày.</span>
		</div>
	</section>

	<!-- SECTION 4.5: THÔNG TIN ĐƠN VỊ CHỦ QUẢN & 6 ƯU ĐÃI CHÍNH THỨC -->
	<?php
	$about_legal_name  = nexxi_kids_setting( 'nexxi_kids_legal_name' );
	$about_tax_id      = nexxi_kids_setting( 'nexxi_kids_tax_id' );
	$about_address     = nexxi_kids_setting( 'nexxi_kids_address' );
	$about_hotline     = nexxi_kids_setting( 'nexxi_kids_hotline' );
	$about_email       = nexxi_kids_setting( 'nexxi_kids_email' );
	$about_chat        = nexxi_kids_setting( 'nexxi_kids_chat_url' );
	$about_privacy_url = nexxi_kids_page_url( 'chinh-sach-bao-mat' );
	$about_terms_url   = nexxi_kids_page_url( 'dieu-khoan-su-dung' );
	$about_offers      = array(
		'Giảm giá lên đến 40%',
		'Freeship đơn đặt mua mới & đơn lỗi NSX',
		'Đổi hàng 15 ngày (hỗ trợ ship 1 chiều khi đổi size/màu/mẫu)',
		'Mua 2 sản phẩm giảm thêm 5%',
		'Mua 3 sản phẩm giảm thêm 7%',
		'Mua 4 sản phẩm giảm thêm 10%',
	);
	?>
	<section id="thong-tin-phap-ly" class="bg-surface-container-lowest rounded-3xl p-space-lg md:p-space-xl shadow-[0_8px_24px_-4px_rgba(27,42,89,0.05)] border border-outline-variant/15 scroll-mt-28">
		<div class="max-w-3xl mb-space-lg">
			<span class="inline-flex items-center gap-1.5 font-label-sm text-label-sm text-secondary bg-secondary-fixed px-space-md py-1 rounded-full uppercase font-bold">
				<span class="material-symbols-outlined text-[16px]">verified</span>
				<span>Minh bạch pháp lý &amp; Chính sách bán hàng</span>
			</span>
			<h2 class="font-headline-lg text-headline-lg-mobile md:text-headline-lg text-primary mt-space-xs">Thông Tin Đơn Vị Chủ Quản &amp; 6 Ưu Đãi Chính Thức</h2>
		</div>

		<div class="grid grid-cols-1 lg:grid-cols-12 gap-space-lg">
			<div class="lg:col-span-7 bg-surface-container-low rounded-2xl p-space-lg space-y-3">
				<div class="flex items-center gap-2 text-primary">
					<span class="w-10 h-10 rounded-full bg-primary text-on-primary flex items-center justify-center shrink-0">
						<span class="material-symbols-outlined text-[20px]">storefront</span>
					</span>
					<h3 class="font-title-md text-title-md text-primary font-bold m-0"><?php echo esc_html( $about_legal_name ); ?></h3>
				</div>

				<ul class="space-y-2 font-body-md text-body-md text-on-surface-variant m-0 p-0 list-none">
					<li><strong class="text-primary">MST / Mã số HKD:</strong> <?php echo esc_html( $about_tax_id ); ?></li>
					<li><strong class="text-primary">Đăng ký lần đầu:</strong> 27/04/2016 · <strong class="text-primary">Thay đổi lần thứ 2:</strong> 17/11/2026</li>
					<li><strong class="text-primary">Nơi cấp:</strong> Phòng Kinh tế, Hạ tầng và Đô thị Tân Sơn Nhì - TP. Hồ Chí Minh</li>
					<li><strong class="text-primary">Địa chỉ trụ sở:</strong> <?php echo esc_html( $about_address ); ?></li>
					<li>
						<strong class="text-primary">Hotline/Zalo:</strong>
						<a class="text-secondary font-bold hover:underline" href="<?php echo esc_url( nexxi_kids_tel( $about_hotline ) ); ?>"><?php echo esc_html( $about_hotline ); ?></a>
						<?php if ( $about_chat ) : ?>
							· <a class="text-primary font-semibold hover:text-secondary underline" href="<?php echo esc_url( $about_chat ); ?>" target="_blank" rel="noopener noreferrer">Nhắn tin Zalo</a>
						<?php endif; ?>
					</li>
					<li>
						<strong class="text-primary">Email liên hệ:</strong>
						<a class="text-primary font-semibold hover:text-secondary underline" href="<?php echo esc_url( 'mailto:' . $about_email ); ?>"><?php echo esc_html( $about_email ); ?></a>
					</li>
				</ul>

				<div class="pt-2 flex flex-wrap items-center gap-space-sm">
					<a href="https://online.gov.vn/nen-tang/7e10ce7d-19e7-47bc-a785-5cf68d3a1247" target="_blank" rel="noopener noreferrer" aria-label="Đã thông báo Bộ Công Thương" class="inline-flex items-center gap-2 bg-surface-container-lowest px-3 py-2 rounded-xl border border-outline-variant/30 hover:border-secondary transition-colors no-underline">
						<img src="{{STITCH_ASSET}}/images/da-thong-bao-bct.png" alt="Đã thông báo Bộ Công Thương" width="230" height="86" class="h-10 w-auto object-contain" style="height:40px;width:auto;">
						<span class="font-label-sm text-label-sm text-primary font-bold inline-flex items-center gap-1">Hồ sơ Bộ Công Thương <span class="material-symbols-outlined text-[15px] text-secondary">open_in_new</span></span>
					</a>
				</div>

				<div class="pt-1 flex flex-wrap items-center gap-space-sm font-label-md text-label-md">
					<a class="inline-flex items-center gap-1.5 text-secondary font-bold hover:underline" href="<?php echo esc_url( $about_privacy_url ); ?>">
						<span class="material-symbols-outlined text-[18px]">policy</span>
						<span>Chính sách bảo mật thông tin</span>
					</a>
					<span class="text-outline">·</span>
					<a class="inline-flex items-center gap-1.5 text-primary font-bold hover:text-secondary hover:underline" href="<?php echo esc_url( $about_terms_url ); ?>">
						<span class="material-symbols-outlined text-[18px]">gavel</span>
						<span>Điều khoản sử dụng &amp; mua hàng</span>
					</a>
				</div>
			</div>

			<div class="lg:col-span-5 bg-secondary-fixed/40 rounded-2xl p-space-lg border border-secondary-fixed flex flex-col justify-between gap-space-md">
				<div>
					<div class="flex items-center gap-2 mb-space-sm">
						<span class="w-10 h-10 rounded-full bg-secondary text-on-secondary flex items-center justify-center shrink-0">
							<span class="material-symbols-outlined text-[20px]">local_offer</span>
						</span>
						<h3 class="font-title-md text-title-md text-primary font-bold m-0">6 Ưu Đãi Chính Thức Trên nexxi.vn</h3>
					</div>
					<ul class="space-y-2.5 m-0 p-0 list-none">
						<?php foreach ( $about_offers as $offer_text ) : ?>
						<li class="flex items-center gap-2 font-body-md text-body-md text-primary font-semibold bg-surface-container-lowest/90 px-3.5 py-2 rounded-xl shadow-sm">
							<span class="material-symbols-outlined text-secondary text-[18px] shrink-0">check_circle</span>
							<span><?php echo esc_html( $offer_text ); ?></span>
						</li>
						<?php endforeach; ?>
					</ul>
				</div>
			</div>
		</div>
	</section>

	<!-- SECTION 5: CÙNG NEXXI CHỌN PHONG CÁCH CHO BÉ (CTA) -->
	<section class="relative rounded-3xl bg-primary text-on-primary p-space-lg md:p-space-xl overflow-hidden shadow-xl text-center">
		<div class="absolute -top-20 -left-20 w-72 h-72 rounded-full bg-secondary-container/25 blur-3xl pointer-events-none"></div>
		<div class="absolute -bottom-20 -right-20 w-72 h-72 rounded-full bg-tertiary-fixed/20 blur-3xl pointer-events-none"></div>

		<div class="relative z-10 max-w-2xl mx-auto flex flex-col items-center gap-space-md">
			<span class="px-space-md py-1 rounded-full bg-secondary-fixed text-on-secondary-fixed font-label-sm text-label-sm uppercase font-bold">Cùng bé tỏa sáng mỗi ngày</span>
			<h2 class="font-headline-lg text-headline-lg-mobile md:text-headline-lg text-on-primary">Cùng NEXXI chọn phong cách cho bé</h2>
			<p class="font-body-lg text-body-lg text-primary-fixed leading-relaxed">
				Dù là trang phục đi học, đi chơi hay dành cho những dịp đặc biệt, NEXXI mong được cùng ba mẹ chọn những bộ đồ giúp bé thoải mái và tự tin thể hiện nét riêng.
			</p>
			<p class="font-headline-sm text-headline-sm text-tertiary-fixed font-bold tracking-wide">
				“NEXXI – Phong cách khác, giá trị khác.”
			</p>
			<div class="flex flex-wrap items-center justify-center gap-space-sm pt-2">
				<a class="inline-flex items-center gap-2 px-space-xl py-3.5 rounded-full bg-secondary-container hover:bg-secondary text-on-secondary font-label-lg text-label-lg font-bold shadow-lg transition-all no-underline" href="<?php echo esc_url( $shop_url ); ?>">
					<span class="material-symbols-outlined text-[20px]">shopping_bag</span>
					<span>Khám phá Cửa hàng</span>
				</a>
				<a class="inline-flex items-center gap-2 px-space-lg py-3.5 rounded-full bg-surface-container-lowest text-primary hover:bg-secondary-fixed hover:text-on-secondary-fixed font-label-lg text-label-lg font-bold shadow-md transition-all no-underline" href="<?php echo esc_url( $contact_url ); ?>">
					<span class="material-symbols-outlined text-[20px]">chat</span>
					<span>Liên hệ &amp; Hợp tác sỉ</span>
				</a>
			</div>
		</div>
	</section>

</div>
</main>
	<?php
	return ob_get_clean();
}

/** Contact page: info cards, form, editor content and map. */
function nexxi_kids_contact_body( $post ) {
	$legal_name = nexxi_kids_setting( 'nexxi_kids_legal_name' );
	$tax_id = nexxi_kids_setting( 'nexxi_kids_tax_id' );
	$hotline = nexxi_kids_setting( 'nexxi_kids_hotline' );
	$email = nexxi_kids_setting( 'nexxi_kids_email' );
	$address = nexxi_kids_setting( 'nexxi_kids_address' );
	$hours = nexxi_kids_setting( 'nexxi_kids_hours' );
	$chat = nexxi_kids_setting( 'nexxi_kids_chat_url' );
	$map = nexxi_kids_setting( 'nexxi_kids_map_embed' );
	$has_legal_card = (bool) ( $legal_name || $tax_id || $address );
	$address_display = $address ? preg_replace( '/\bThành phố Hồ Chí Minh\b/u', 'TP. Hồ Chí Minh', $address ) : '';
	$address_map_url = ( $address && ! $map ) ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $address ) : '';
	$legal_rows      = array();
	if ( $tax_id ) {
		$legal_rows[] = array( 'MST / Mã số HKD:', $tax_id, '', true );
	}
	$legal_rows[] = array( 'Đăng ký lần đầu:', '27/04/2016', '', false );
	$legal_rows[] = array( 'Thay đổi lần thứ 2:', '17/11/2026', '', false );
	$legal_rows[] = array( 'Nơi cấp:', 'Phòng Kinh tế, Hạ tầng và Đô thị Tân Sơn Nhì - TP. Hồ Chí Minh', '', false );
	if ( $address_display ) {
		$legal_rows[] = array( 'Địa chỉ trụ sở:', $address_display, $address_map_url, false );
	}

	$cards = array();
	$cards[] = array( 'call', 'Hotline tư vấn', $hotline, nexxi_kids_tel( $hotline ) );
	if ( $hours ) { $cards[] = array( 'schedule', 'Giờ mở cửa', $hours, '' ); }
	if ( $chat ) {
		$zalo_label = false !== stripos( $chat, 'zalo.me' ) ? 'Zalo: ' . $hotline : 'Nhắn tin trực tuyến';
		$cards[] = array( 'forum', 'Nhắn tin Zalo', $zalo_label, $chat );
	}
	if ( $email ) { $cards[] = array( 'mail', 'Email', $email, 'mailto:' . $email ); }

	$status          = isset( $_GET['nexxi_contact'] ) ? sanitize_key( wp_unslash( $_GET['nexxi_contact'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$consent_status  = isset( $_GET['contact_consent'] ) ? sanitize_key( wp_unslash( $_GET['contact_consent'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$notice          = '';
	if ( 'sent' === $status ) {
		$notice = '<div class="bg-secondary-fixed/50 text-on-secondary-fixed rounded-lg p-space-md font-label-md text-label-md flex items-center gap-space-xs" role="status"><span class="material-symbols-outlined text-secondary">check_circle</span>Cảm ơn mẹ! NEXXI đã nhận được lời nhắn và sẽ phản hồi trong thời gian sớm.</div>';
	} elseif ( 'missing' === $consent_status ) {
		$notice = '<div class="bg-error-container text-on-error-container rounded-lg p-space-md font-label-md text-label-md flex items-center gap-space-xs" role="alert"><span class="material-symbols-outlined">error</span>Vui lòng đánh dấu xác nhận từ đủ 18 tuổi trở lên và đồng ý Chính sách bảo mật trước khi gửi lời nhắn cho NEXXI.</div>';
	} elseif ( 'error' === $status ) {
		$notice = '<div class="bg-error-container text-on-error-container rounded-lg p-space-md font-label-md text-label-md flex items-center gap-space-xs" role="alert"><span class="material-symbols-outlined">error</span>Mẹ kiểm tra lại họ tên, số điện thoại/email và lời nhắn giúp NEXXI nhé.</div>';
	}
	$input          = 'w-full bg-surface-container-low px-space-md py-3 rounded-lg font-body-md text-body-md text-on-surface outline-none focus:ring-2 focus:ring-secondary-container';
	$privacy_url    = nexxi_kids_page_url( 'chinh-sach-bao-mat' );
	$contact_action = nexxi_kids_page_url( 'lien-he' );
	if ( ! $contact_action ) {
		$contact_action = home_url( '/lien-he/' );
	}

	ob_start(); ?>
<style id="nexxi-contact-legal-card-style" data-no-optimize="1">
.nexxi-legal-card{display:flex;align-items:flex-start;gap:14px}
.nexxi-legal-card__body{flex:1 1 auto;min-width:0}
.nexxi-legal-card__eyebrow{display:block;font-family:"Quicksand",sans-serif;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#7A6356;line-height:1.4}
.nexxi-legal-card__title{margin:4px 0 12px;padding-bottom:10px;border-bottom:1px solid rgba(45,30,23,.08);font-family:"Quicksand",sans-serif;font-size:17px;font-weight:700;line-height:1.35;color:#2D1E17;letter-spacing:-.01em}
.nexxi-legal-card__list{margin:0;padding:0;display:flex;flex-direction:column;gap:8px}
.nexxi-legal-card__row{display:grid;grid-template-columns:132px minmax(0,1fr);column-gap:12px;row-gap:2px;align-items:baseline}
.nexxi-legal-card__label{margin:0;font-family:"Nunito Sans",sans-serif;font-size:12.5px;font-weight:600;line-height:1.5;color:#7A6356}
.nexxi-legal-card__val{margin:0;font-family:"Nunito Sans",sans-serif;font-size:13.5px;font-weight:500;line-height:1.55;color:#2D1E17;overflow-wrap:anywhere}
.nexxi-legal-card__val--code{font-weight:600;font-variant-numeric:tabular-nums;letter-spacing:.01em}
.nexxi-legal-card__map{color:#2D1E17;text-decoration:none;border-bottom:1px dashed rgba(122,99,86,.45);transition:color .15s ease,border-color .15s ease}
.nexxi-legal-card__map:hover{color:#ae3115;border-bottom-color:#ae3115}
@media (max-width:520px){
	.nexxi-legal-card__title{font-size:16px}
	.nexxi-legal-card__row{grid-template-columns:1fr;row-gap:1px}
	.nexxi-legal-card__list{gap:9px}
}
</style>
<div class="grid grid-cols-1 lg:grid-cols-12 gap-gutter items-start">
<div class="lg:col-span-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-space-md">
<?php if ( $has_legal_card ) : ?>
<div class="sm:col-span-2 lg:col-span-1 bg-surface-container-lowest rounded-xl p-space-md shadow-[0_8px_24px_-4px_rgba(27,42,89,0.05)] nexxi-legal-card">
<span class="w-11 h-11 rounded-full bg-secondary-fixed text-secondary flex items-center justify-center shrink-0" style="margin-top:2px;"><span class="material-symbols-outlined text-[22px]">storefront</span></span>
<div class="nexxi-legal-card__body">
<span class="nexxi-legal-card__eyebrow">Thông tin đơn vị &amp; Trụ sở</span>
<?php if ( $legal_name ) : ?>
<h2 class="nexxi-legal-card__title"><?php echo esc_html( $legal_name ); ?></h2>
<?php endif; ?>
<dl class="nexxi-legal-card__list">
<?php foreach ( $legal_rows as $row ) : ?>
<div class="nexxi-legal-card__row">
<dt class="nexxi-legal-card__label"><?php echo esc_html( $row[0] ); ?></dt>
<dd class="nexxi-legal-card__val<?php echo $row[3] ? ' nexxi-legal-card__val--code' : ''; ?>">
<?php if ( '' !== $row[2] ) : ?>
<a class="nexxi-legal-card__map" href="<?php echo esc_url( $row[2] ); ?>" target="_blank" rel="noopener noreferrer" title="Xem vị trí trên Google Maps"><?php echo esc_html( $row[1] ); ?></a>
<?php else : ?>
<?php echo esc_html( $row[1] ); ?>
<?php endif; ?>
</dd>
</div>
<?php endforeach; ?>
</dl>
</div>
</div>
<?php endif; ?>
<?php foreach ( $cards as $card ) :
	$tag = $card[3] ? 'a' : 'div'; ?>
<<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="bg-surface-container-lowest rounded-xl p-space-md shadow-[0_8px_24px_-4px_rgba(27,42,89,0.05)] flex items-start gap-space-sm<?php echo $card[3] ? ' hover:shadow-lg transition-all' : ''; ?>"<?php echo $card[3] ? ' href="' . esc_url( $card[3] ) . '"' . ( 0 === strpos( $card[3], 'http' ) ? ' target="_blank" rel="noopener"' : '' ) : ''; ?>>
<span class="w-11 h-11 rounded-full bg-secondary-fixed text-secondary flex items-center justify-center shrink-0"><span class="material-symbols-outlined text-[22px]"><?php echo esc_html( $card[0] ); ?></span></span>
<span class="block"><span class="block font-label-sm text-label-sm text-outline uppercase"><?php echo esc_html( $card[1] ); ?></span><span class="block font-title-md text-title-md text-primary font-bold mt-0.5"><?php echo nl2br( esc_html( $card[2] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></span>
</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<?php endforeach; ?>
</div>
<form class="lg:col-span-7 bg-surface-container-lowest rounded-xl p-space-lg md:p-space-xl shadow-[0_8px_24px_-4px_rgba(27,42,89,0.05)] space-y-space-md" id="contact" action="<?php echo esc_url( $contact_action ); ?>" method="post">
<div><span class="font-label-sm text-label-sm text-secondary uppercase tracking-widest font-bold">Gửi lời nhắn</span><h2 class="font-headline-md text-headline-md text-primary mt-space-xs">Mẹ cần NEXXI hỗ trợ điều gì?</h2></div>
<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-space-md">
<label class="block"><span class="block font-label-md text-label-md text-primary mb-1">Họ tên của mẹ *</span><input class="<?php echo esc_attr( $input ); ?>" type="text" name="nexxi_name" required maxlength="80" autocomplete="name"></label>
<label class="block"><span class="block font-label-md text-label-md text-primary mb-1">Số điện thoại *</span><input class="<?php echo esc_attr( $input ); ?>" type="tel" name="nexxi_phone" required maxlength="20" autocomplete="tel" inputmode="tel"></label>
</div>
<label class="block"><span class="block font-label-md text-label-md text-primary mb-1">Email</span><input class="<?php echo esc_attr( $input ); ?>" type="email" name="nexxi_email" maxlength="120" autocomplete="email"></label>
<label class="block"><span class="block font-label-md text-label-md text-primary mb-1">Chủ đề</span><select class="<?php echo esc_attr( $input ); ?>" name="nexxi_topic"><option>Tư vấn chọn size</option><option>Đơn hàng &amp; giao hàng</option><option>Hỗ trợ đổi hàng 15 ngày</option><option>Hợp tác</option><option>Khác</option></select></label>
<label class="block"><span class="block font-label-md text-label-md text-primary mb-1">Lời nhắn *</span><textarea class="<?php echo esc_attr( $input ); ?>" name="nexxi_message" rows="5" required maxlength="3000" placeholder="Mẹ cần tư vấn chọn size trang phục, kiểm tra trạng thái đơn hàng hoặc hỗ trợ đổi mẫu trong 15 ngày... (Vui lòng không ghi thông tin nhạy cảm hoặc họ tên, ngày sinh của bé)"></textarea><span class="block font-body-sm text-body-sm text-outline mt-1">Lưu ý: Vui lòng không nhập thông tin nhạy cảm (số tài khoản, CCCD) hoặc họ tên, ngày sinh của bé trong lời nhắn.</span></label>
<label class="hidden" aria-hidden="true">Website<input type="text" name="nexxi_website" tabindex="-1" autocomplete="off"></label>
<div class="p-3 rounded-lg bg-surface-container-low border border-outline-variant/30">
<label class="flex items-start gap-2.5 cursor-pointer font-body-sm text-body-sm text-on-surface-variant leading-relaxed" for="nexxi-contact-consent">
<input id="nexxi-contact-consent" type="checkbox" name="nexxi_contact_consent" value="1" required class="mt-1 w-4 h-4 accent-secondary shrink-0">
<span>Tôi xác nhận từ đủ 18 tuổi trở lên và đồng ý cho NEXXI sử dụng họ tên, số điện thoại/email và nội dung lời nhắn để phản hồi yêu cầu hỗ trợ theo <a class="text-secondary font-semibold underline hover:text-primary transition-colors" href="<?php echo esc_url( $privacy_url ); ?>" target="_blank" rel="noopener">Chính sách bảo mật</a>. <span class="text-secondary">*</span></span>
</label>
</div>
<input type="hidden" name="nexxi_contact_submit" value="1"><input type="hidden" name="nexxi_return" value="<?php echo esc_url( get_permalink( $post ) ); ?>">
<?php wp_nonce_field( 'nexxi_contact', 'nexxi_contact_nonce' ); ?>
<button class="bg-secondary-container hover:bg-secondary text-on-secondary px-space-xl py-3.5 rounded-full font-label-lg text-label-lg font-bold transition-all shadow-[0_12px_28px_-6px_rgba(253,106,73,0.4)] inline-flex items-center gap-space-xs" type="submit"><span class="material-symbols-outlined text-[20px]">send</span> Gửi cho NEXXI</button>
</form>
</div>
<?php
	$html = ob_get_clean();
	$content = nexxi_kids_page_content( $post );
	if ( $content ) { $html .= '<div class="mt-space-xl" id="faq">' . $content . '</div>'; }
	if ( $map ) {
		$html .= '<div class="mt-space-xl rounded-xl overflow-hidden shadow-[0_8px_24px_-4px_rgba(27,42,89,0.05)] bg-surface-container-low"><iframe class="w-full h-[380px] border-0 block" src="' . esc_url( $map ) . '" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen title="Bản đồ cửa hàng NEXXI"></iframe></div>';
	}
	return $html;
}

/** Wishlist page: cards are rendered by stitch-interactions.js via the cards REST route. */
function nexxi_kids_wishlist_body( $post ) {
	$cards = '';
	if ( is_user_logged_in() && class_exists( 'Nexxi_Kids_Catalog' ) ) {
		foreach ( Nexxi_Kids_Catalog::wishlist_ids( get_current_user_id() ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product && $product->is_visible() ) { $cards .= nexxi_kids_card_shop( $product ); }
		}
	}
	$empty = nexxi_kids_empty_state( 'Chưa có mẫu nào trong danh sách', 'Mẹ bấm biểu tượng trái tim trên sản phẩm để lưu lại những mẫu bé yêu thích nhé.', 'Khám phá sản phẩm', nexxi_kids_shop_url() );
	$out = '<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-gutter" data-nexxi-wishlist-grid>' . $cards . '</div>';
	$out .= '<div class="grid grid-cols-1' . ( $cards ? ' hidden' : '' ) . '" data-nexxi-wishlist-empty>' . $empty . '</div>';
	$content = nexxi_kids_page_content( $post );
	return $out . ( $content ? '<div class="mt-space-xl">' . $content . '</div>' : '' );
}

/** Contact form handler (frontend template_redirect + admin-post.php fallback). */
function nexxi_kids_handle_contact() {
	if ( ! headers_sent() ) {
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		@header( 'X-LiteSpeed-Cache-Control: no-cache' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
	$default_return = function_exists( 'nexxi_kids_page_url' ) ? nexxi_kids_page_url( 'lien-he' ) : home_url( '/lien-he/' );
	if ( ! $default_return ) {
		$default_return = home_url( '/lien-he/' );
	}
	$return = isset( $_POST['nexxi_return'] ) ? esc_url_raw( wp_unslash( $_POST['nexxi_return'] ) ) : $default_return;
	$return = wp_validate_redirect( $return, $default_return );
	$fail = static function () use ( $return ) {
		wp_safe_redirect( add_query_arg( 'nexxi_contact', 'error', $return ) . '#contact' );
		exit;
	};
	if ( ! isset( $_POST['nexxi_contact_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nexxi_contact_nonce'] ) ), 'nexxi_contact' ) ) { $fail(); }
	if ( ! empty( $_POST['nexxi_website'] ) ) { wp_safe_redirect( add_query_arg( 'nexxi_contact', 'sent', $return ) . '#contact' ); exit; } // Honeypot.
	if ( empty( $_POST['nexxi_contact_consent'] ) ) {
		wp_safe_redirect( add_query_arg( 'contact_consent', 'missing', remove_query_arg( 'nexxi_contact', $return ) ) . '#contact' );
		exit;
	}
	$name = isset( $_POST['nexxi_name'] ) ? sanitize_text_field( wp_unslash( $_POST['nexxi_name'] ) ) : '';
	$phone = isset( $_POST['nexxi_phone'] ) ? preg_replace( '~[^0-9+ ]~', '', sanitize_text_field( wp_unslash( $_POST['nexxi_phone'] ) ) ) : '';
	$email = isset( $_POST['nexxi_email'] ) ? sanitize_email( wp_unslash( $_POST['nexxi_email'] ) ) : '';
	$topic = isset( $_POST['nexxi_topic'] ) ? sanitize_text_field( wp_unslash( $_POST['nexxi_topic'] ) ) : '';
	$message = isset( $_POST['nexxi_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['nexxi_message'] ) ) : '';
	if ( '' === $name || strlen( preg_replace( '~\D~', '', $phone ) ) < 9 || '' === trim( $message ) ) { $fail(); }

	// Light rate limit: 5 messages per IP per 10 minutes (salted hash key).
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$salt = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : 'nexxi_contact';
	$key  = 'nexxi_contact_' . substr( hash( 'sha256', $salt . '|' . $ip ), 0, 24 );
	$hits = (int) get_transient( $key );
	if ( $hits >= 5 ) { $fail(); }
	set_transient( $key, $hits + 1, 10 * MINUTE_IN_SECONDS );

	$policy_ver = defined( 'NEXXI_CONSENT_POLICY_VERSION' ) ? NEXXI_CONSENT_POLICY_VERSION : '2.3';
	if ( function_exists( 'nexxi_consent_record_server_log' ) ) {
		nexxi_consent_record_server_log(
			array(
				'action'         => 'form_submit',
				'source'         => 'contact_form',
				'purpose'        => 'contact_support',
				'accepted'       => 1,
				'policy_version' => $policy_ver,
				'meta'           => array(
					'page_path' => '/lien-he/',
				),
			)
		);
	}

	$vn_time = wp_date( 'Y-m-d H:i:s (P)' );
	$to = nexxi_kids_setting( 'nexxi_kids_email' );
	$subject = sprintf( '[NEXXI] %s – %s', $topic ? $topic : 'Liên hệ', $name );
	$body = "Họ tên: {$name}\nĐiện thoại: {$phone}\nEmail: {$email}\nChủ đề: {$topic}\n\n{$message}\n\n— Gửi từ " . home_url( '/' ) . "\n[Đối chứng đồng ý] Đã xác nhận 18+ & đồng ý Chính sách bảo mật v{$policy_ver} lúc {$vn_time}";
	$safe_reply_name = trim( (string) preg_replace( '/[\r\n<>",;]+/', '', $name ) );
	$headers = $email ? array( 'Reply-To: ' . ( '' !== $safe_reply_name ? $safe_reply_name : 'Khách hàng' ) . ' <' . $email . '>' ) : array();
	wp_mail( $to, $subject, $body, $headers );
	do_action( 'nexxi_kids_contact_submitted', compact( 'name', 'phone', 'email', 'topic', 'message' ) );
	wp_safe_redirect( add_query_arg( 'nexxi_contact', 'sent', remove_query_arg( 'contact_consent', $return ) ) . '#contact' );
	exit;
}

/**
 * Frontend `template_redirect` handler for `/lien-he/` contact form (bypasses `/wp-admin/admin-post.php`
 * so logged-in `customer` accounts are never intercepted by admin-access restrictions).
 */
function nexxi_kids_handle_contact_frontend_post() {
	if ( is_admin() || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : '';
	if ( 'POST' !== $method || empty( $_POST['nexxi_contact_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return;
	}
	nexxi_kids_handle_contact();
}
add_action( 'template_redirect', 'nexxi_kids_handle_contact_frontend_post', 6 );
add_action( 'admin_post_nexxi_contact', 'nexxi_kids_handle_contact' );
add_action( 'admin_post_nopriv_nexxi_contact', 'nexxi_kids_handle_contact' );

/** REST: Stitch-styled shop cards for a list of product IDs (wishlist page for guests). */
function nexxi_kids_register_card_route() {
	register_rest_route( 'nexxi/v1', '/cards', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'args'                => array( 'ids' => array( 'type' => 'string', 'required' => true ) ),
		'callback'            => static function ( WP_REST_Request $request ) {
			$ids = array_slice( array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'ids' ) ) ) ), 0, 60 );
			$html = '';
			$found = array();
			foreach ( $ids as $id ) {
				$product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
				if ( ! $product || ! $product->is_visible() || 'publish' !== $product->get_status() ) { continue; }
				$html .= nexxi_kids_card_shop( $product );
				$found[] = $id;
			}
			return rest_ensure_response( array( 'ids' => $found, 'html' => $html ) );
		},
	) );
}
add_action( 'rest_api_init', 'nexxi_kids_register_card_route' );
