<?php
/** Trang công khai [nha_cho_phuc_sinh] và banner (widget hoặc [ncps_banner]). */

defined( 'ABSPATH' ) || exit;

const NCPS_FONTS = 'https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600&family=Lora:ital,wght@0,500;0,600;1,500&display=swap';

function ncps_page_url() {
	$id = (int) get_option( 'ncps_page_id' );
	return $id ? (string) get_permalink( $id ) : '';
}

add_shortcode( 'nha_cho_phuc_sinh', 'ncps_shortcode' );
function ncps_shortcode() {
	wp_enqueue_style( 'ncps-fonts', NCPS_FONTS, array(), null );
	wp_enqueue_script( 'ncps-app', NCPS_URL . 'assets/app.js', array(), NCPS_VERSION, true );
	$config = array(
		'people'    => rest_url( 'ncps/v1/people' ),
		'reactions' => rest_url( 'ncps/v1/reactions' ),
		'requests'  => rest_url( 'ncps/v1/requests' ),
		// Chỉ cần khi quản trị viên xem bản nháp.
		'nonce'     => current_user_can( NCPS_CAP ) ? wp_create_nonce( 'wp_rest' ) : '',
		'places'    => NCPS_PLACES,
	);
	wp_add_inline_script( 'ncps-app', 'window.NCPS = ' . wp_json_encode( $config ) . ';', 'before' );

	// Nội dung nằm trong shadow DOM để CSS của giao diện web và của module không ảnh hưởng nhau.
	ob_start();
	?>
<div id="ncps"><p>Đang mở danh sách…</p><noscript><p>Trang này cần bật JavaScript để tìm kiếm.</p></noscript></div>
<template id="ncps-template">
<link rel="stylesheet" href="<?php echo esc_url( NCPS_URL . 'assets/app.css?ver=' . NCPS_VERSION ); ?>">
<?php require NCPS_DIR . 'includes/template.html'; ?>
</template>
	<?php
	return ob_get_clean();
}

// Danh sách tên người đã qua đời: không đưa vào kết quả tìm kiếm của Google, như bản demo.
add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( is_page( (int) get_option( 'ncps_page_id' ) ) && get_option( 'ncps_page_id' ) ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}
);

/* ---------- Banner ---------- */

/** Banner chỉ hiện khi trang đã công khai, nên có thể đặt sẵn trước. */
function ncps_banner() {
	$id = (int) get_option( 'ncps_page_id' );
	if ( ! $id || 'publish' !== get_post_status( $id ) ) {
		return '';
	}
	wp_enqueue_style( 'ncps-fonts', NCPS_FONTS, array(), null );
	wp_enqueue_style( 'ncps-banner', NCPS_URL . 'assets/banner.css', array(), NCPS_VERSION );
	return '<a class="ncps-banner" href="' . esc_url( ncps_page_url() ) . '">'
		. '<span class="ncps-banner-name">Nhà Chờ Phục Sinh</span>'
		. '<span class="ncps-banner-text">Tìm vị trí, ngày giỗ và thắp nến tưởng nhớ người thân</span></a>';
}
add_shortcode( 'ncps_banner', 'ncps_banner' );

class NCPS_Banner_Widget extends WP_Widget {
	public function __construct() {
		parent::__construct( 'ncps_banner', 'Nhà Chờ Phục Sinh: banner', array( 'description' => 'Banner dẫn tới trang Nhà Chờ Phục Sinh.' ) );
	}
	public function widget( $args, $instance ) {
		$html = ncps_banner();
		if ( $html ) {
			echo $args['before_widget'] . $html . $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}
	public function form( $instance ) {
		echo '<p>Banner tự hiện khi trang Nhà Chờ Phục Sinh được công khai.</p>';
		return 'noform';
	}
}
add_action(
	'widgets_init',
	function () {
		register_widget( 'NCPS_Banner_Widget' );
	}
);
