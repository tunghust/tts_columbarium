<?php
/**
 * Các địa chỉ công khai mà trang gọi tới. Không dùng nonce: người xem không đăng nhập,
 * và trang có thể nằm trong bộ nhớ đệm lâu hơn thời hạn của nonce.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	function () {
		$public = array( 'permission_callback' => '__return_true' );
		$id     = array( 'type' => 'integer', 'minimum' => 1, 'required' => true );
		register_rest_route( 'ncps/v1', '/people', array( 'methods' => 'GET', 'callback' => 'ncps_rest_people' ) + $public );
		register_rest_route(
			'ncps/v1',
			'/reactions',
			array(
				array( 'methods' => 'GET', 'callback' => 'ncps_rest_totals', 'args' => array( 'person' => $id ) ) + $public,
				array(
					'methods'  => 'POST',
					'callback' => 'ncps_rest_react',
					'args'     => array(
						'person'  => $id,
						'type'    => array( 'type' => 'string', 'enum' => array_keys( NCPS_REACTIONS ), 'required' => true ),
						'visitor' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{32}$', 'required' => true ),
					),
				) + $public,
			)
		);
		$text = array( 'type' => 'string', 'default' => '' );
		register_rest_route(
			'ncps/v1',
			'/requests',
			array(
				'methods'  => 'POST',
				'callback' => 'ncps_rest_request',
				'args'     => array(
					'person'  => $id,
					'values'  => array( 'type' => 'object', 'required' => true ),
					'note'    => $text,
					'sender'  => $text,
					'contact' => $text,
					'website' => $text, // bẫy máy gửi thư rác: người thật không thấy ô này
				),
			) + $public
		);
	}
);

function ncps_no_cache( $data ) {
	$r = rest_ensure_response( $data );
	$r->header( 'Cache-Control', 'no-cache, must-revalidate, max-age=0' );
	$r->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
	$r->header( 'X-Robots-Tag', 'noindex' );
	return $r;
}

/** Trang ở dạng nháp thì chỉ quản trị viên xem được danh sách. */
function ncps_is_open() {
	return current_user_can( NCPS_CAP ) || 'publish' === get_post_status( (int) get_option( 'ncps_page_id' ) );
}

function ncps_visible_person( $id ) {
	$p = ncps_is_open() ? ncps_person( $id ) : null;
	if ( ! $p || (int) $p['hidden'] ) {
		return new WP_Error( 'ncps_missing', 'Không tìm thấy người này trong danh sách.', array( 'status' => 404 ) );
	}
	return $p;
}

/** Giới hạn số lần gửi theo địa chỉ mạng. Chỉ giữ mã băm, trong thời gian ngắn. */
function ncps_too_many( $what, $limit, $seconds ) {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '';
	$key = 'ncps_' . $what . '_' . substr( wp_hash( $ip . '|' . floor( time() / $seconds ) ), 0, 20 );
	$n   = (int) get_transient( $key );
	if ( $n >= $limit ) {
		return new WP_Error( 'ncps_limit', 'Đã nhận quá nhiều lượt gửi từ mạng này. Xin thử lại sau.', array( 'status' => 429 ) );
	}
	set_transient( $key, $n + 1, $seconds );
	return false;
}

function ncps_public_data() {
	global $wpdb;
	$people = array();
	$sql    = 'SELECT * FROM ' . ncps_table( 'people' ) . ' WHERE hidden = 0 ORDER BY place DESC, row_code, cell_no, id';
	foreach ( $wpdb->get_results( $sql, ARRAY_A ) as $p ) {
		$people[] = array(
			'id' => (int) $p['id'],
			's'  => $p['saint'],
			'n'  => $p['name'],
			'b'  => $p['birth'],
			'by' => (int) $p['birth_y'],
			'd'  => $p['death'],
			'dy' => (int) $p['death_y'],
			'dm' => (int) $p['death_m'],
			'dd' => (int) $p['death_d'],
			'p'  => $p['place'],
			'r'  => $p['row_code'],
			'o'  => (int) $p['cell_no'],
			'e'  => (int) $p['cell_end'],
		);
	}
	return array( 'updated' => (string) get_option( 'ncps_updated', '' ), 'rows' => ncps_rows(), 'people' => $people );
}

function ncps_rest_people() {
	if ( ! ncps_is_open() ) {
		return new WP_Error( 'ncps_closed', 'Trang chưa được công khai.', array( 'status' => 404 ) );
	}
	return ncps_no_cache( ncps_public_data() );
}

function ncps_rest_totals( $req ) {
	$p = ncps_visible_person( $req['person'] );
	return is_wp_error( $p ) ? $p : ncps_no_cache( ncps_totals( $p['id'] ) );
}

function ncps_rest_react( $req ) {
	global $wpdb;
	$p = ncps_visible_person( $req['person'] );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	// Ngưỡng rộng vì nhiều người có thể dùng chung wifi nhà thờ.
	$limit = ncps_too_many( 'react', 400, 10 * MINUTE_IN_SECONDS );
	if ( $limit ) {
		return $limit;
	}
	$ok = $wpdb->query(
		$wpdb->prepare(
			'INSERT IGNORE INTO ' . ncps_table( 'reactions' ) . ' (person_id, type, day, visitor) VALUES (%d, %s, %s, %s)',
			$p['id'],
			$req['type'],
			current_time( 'Y-m-d' ),
			hash_hmac( 'sha256', $req['visitor'], wp_salt() )
		)
	);
	if ( false === $ok ) {
		return new WP_Error( 'ncps_db', 'Chưa lưu được, xin thử lại.', array( 'status' => 500 ) );
	}
	return ncps_no_cache( ncps_totals( $p['id'] ) );
}

function ncps_rest_request( $req ) {
	global $wpdb;
	if ( '' !== $req['website'] ) {
		return ncps_no_cache( array( 'ok' => true ) );
	}
	$p = ncps_visible_person( $req['person'] );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	$sender  = trim( sanitize_text_field( $req['sender'] ) );
	$contact = trim( sanitize_text_field( $req['contact'] ) );
	$note    = trim( sanitize_textarea_field( $req['note'] ) );
	if ( '' === $sender || '' === $contact ) {
		return new WP_Error( 'ncps_sender', 'Xin ghi tên và số điện thoại hoặc email của người gửi để giáo xứ có thể hỏi lại.', array( 'status' => 400 ) );
	}
	if ( mb_strlen( $sender ) > 190 || mb_strlen( $contact ) > 190 || mb_strlen( $note ) > 2000 ) {
		return new WP_Error( 'ncps_long', 'Nội dung gửi quá dài.', array( 'status' => 400 ) );
	}

	$old    = ncps_values( $p );
	$values = array();
	foreach ( $old as $f => $v ) {
		$values[ $f ] = isset( $req['values'][ $f ] ) && is_scalar( $req['values'][ $f ] ) ? $req['values'][ $f ] : $v;
	}
	// Đổi số ô mà không nói tới ô cuối thì giữ nguyên số ô người này đang chiếm.
	if ( ! isset( $req['values']['cell_end'] ) ) {
		$values['cell_end'] = (int) $values['cell_no'] + $old['cell_end'] - $old['cell_no'];
	}
	$checked = ncps_validate( $values, $p );
	if ( is_wp_error( $checked ) ) {
		return $checked;
	}
	$proposed = array();
	foreach ( $old as $f => $v ) {
		if ( (string) $checked[ $f ] !== (string) $v ) {
			$proposed[ $f ] = $checked[ $f ];
		}
	}
	if ( ! $proposed && '' === $note ) {
		return new WP_Error( 'ncps_same', 'Chưa có thay đổi nào. Xin sửa phần cần đính chính hoặc ghi vào ô ghi chú.', array( 'status' => 400 ) );
	}

	$limit = ncps_too_many( 'request', 10, HOUR_IN_SECONDS );
	if ( $limit ) {
		return $limit;
	}
	$ok = $wpdb->insert(
		ncps_table( 'requests' ),
		array(
			'person_id'      => $p['id'],
			'proposed'       => wp_json_encode( (object) $proposed, JSON_UNESCAPED_UNICODE ),
			'note'           => $note,
			'sender_name'    => $sender,
			'sender_contact' => $contact,
			'created_at'     => current_time( 'mysql' ),
		)
	);
	if ( ! $ok ) {
		return new WP_Error( 'ncps_db', 'Chưa gửi được, xin thử lại.', array( 'status' => 500 ) );
	}
	$to = get_option( 'ncps_notify', get_option( 'admin_email' ) );
	if ( $to ) {
		// Thư chỉ báo có yêu cầu; tên và số liên lạc của người gửi chỉ xem trong trang quản trị.
		wp_mail(
			$to,
			'[Nhà Chờ Phục Sinh] Có yêu cầu cập nhật thông tin',
			'Có người vừa gửi yêu cầu cập nhật thông tin của ' . ncps_full_name( $p ) . ' (' . ncps_position( $p ) . ").\n\nXem và duyệt tại: " . admin_url( 'admin.php?page=ncps' )
		);
	}
	return ncps_no_cache( array( 'ok' => true ) );
}
