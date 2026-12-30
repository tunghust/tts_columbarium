<?php
/**
 * Plugin Name: Nhà Chờ Phục Sinh
 * Description: Trang tìm vị trí hài cốt thân nhân, ngày giỗ, tưởng nhớ (thắp nến, dâng hoa, cầu nguyện) và nhận yêu cầu cập nhật thông tin để quản trị viên duyệt.
 * Version: 1.0.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Giáo xứ Tân Thái Sơn
 * Text Domain: nha-cho-phuc-sinh
 */

defined( 'ABSPATH' ) || exit;

define( 'NCPS_VERSION', '1.0.1' );
define( 'NCPS_FILE', __FILE__ );
define( 'NCPS_DIR', plugin_dir_path( __FILE__ ) );
define( 'NCPS_URL', plugin_dir_url( __FILE__ ) );
define( 'NCPS_CAP', 'manage_options' );

require NCPS_DIR . 'includes/data.php';
require NCPS_DIR . 'includes/import.php';
require NCPS_DIR . 'includes/rest.php';
require NCPS_DIR . 'includes/public.php';
if ( is_admin() ) {
	require NCPS_DIR . 'includes/admin.php';
}

register_activation_hook( __FILE__, 'ncps_activate' );

/** Tạo bảng, nạp dữ liệu lần đầu và tạo trang ở dạng bản nháp. Bật lại plugin không làm mất gì. */
function ncps_activate() {
	ncps_install_tables();
	global $wpdb;
	if ( ! (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . ncps_table( 'people' ) ) ) {
		$data = ncps_parse_file( file_get_contents( NCPS_DIR . 'data/seed.json' ) );
		if ( ! is_wp_error( $data ) ) {
			ncps_import( $data, true );
		}
	}
	ncps_ensure_page();
}

/** Trang chứa module. Lần đầu là bản nháp để xem trước; quản trị viên bấm nút để công khai. */
function ncps_ensure_page() {
	$id = (int) get_option( 'ncps_page_id' );
	if ( $id && get_post( $id ) && 'trash' !== get_post_status( $id ) ) {
		return $id;
	}
	$id = wp_insert_post(
		array(
			'post_type'      => 'page',
			'post_status'    => 'draft',
			'post_title'     => 'Nhà Chờ Phục Sinh',
			'post_name'      => 'nha-cho-phuc-sinh',
			'post_content'   => '[nha_cho_phuc_sinh]',
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
		)
	);
	if ( $id && ! is_wp_error( $id ) ) {
		// Giao diện Flatsome có mẫu trang trống, dùng cùng mẫu với trang triển lãm.
		if ( locate_template( 'page-blank.php' ) ) {
			update_post_meta( $id, '_wp_page_template', 'page-blank.php' );
		}
		update_option( 'ncps_page_id', $id );
	}
	return (int) $id;
}

add_action(
	'plugins_loaded',
	function () {
		if ( get_option( 'ncps_db_version' ) && NCPS_VERSION !== get_option( 'ncps_db_version' ) ) {
			ncps_install_tables();
		}
	}
);
