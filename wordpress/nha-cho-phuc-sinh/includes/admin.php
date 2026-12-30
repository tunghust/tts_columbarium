<?php
/** Màn hình quản trị: duyệt yêu cầu, sửa danh sách, nhập Excel, cài đặt. */

defined( 'ABSPATH' ) || exit;

const NCPS_STATUSES = array(
	'pending'  => 'Chờ duyệt',
	'approved' => 'Đã duyệt',
	'rejected' => 'Không duyệt',
);

add_action(
	'admin_menu',
	function () {
		$n     = ncps_pending_count();
		$badge = $n ? ' <span class="awaiting-mod">' . $n . '</span>' : '';
		add_menu_page( 'Nhà Chờ Phục Sinh', 'Nhà Chờ Phục Sinh' . $badge, NCPS_CAP, 'ncps', 'ncps_screen_requests', 'dashicons-building', 26 );
		add_submenu_page( 'ncps', 'Yêu cầu cập nhật', 'Yêu cầu cập nhật' . $badge, NCPS_CAP, 'ncps', 'ncps_screen_requests' );
		add_submenu_page( 'ncps', 'Danh sách', 'Danh sách', NCPS_CAP, 'ncps-people', 'ncps_screen_people' );
		add_submenu_page( 'ncps', 'Nhập từ Excel', 'Nhập từ Excel', NCPS_CAP, 'ncps-import', 'ncps_screen_import' );
		add_submenu_page( 'ncps', 'Trang và banner', 'Trang và banner', NCPS_CAP, 'ncps-settings', 'ncps_screen_settings' );
	}
);

/* ---------- Dùng chung ---------- */

function ncps_admin_url( $page, $args = array() ) {
	return add_query_arg( array( 'page' => $page ) + $args, admin_url( 'admin.php' ) );
}

/** Chuyển trang và hiện một câu thông báo cho đúng người vừa bấm. */
function ncps_done( $url, $message, $type = 'success' ) {
	set_transient( 'ncps_notice_' . get_current_user_id(), array( $type, $message ), MINUTE_IN_SECONDS );
	wp_safe_redirect( $url );
	exit;
}

function ncps_notice() {
	$key = 'ncps_notice_' . get_current_user_id();
	$n   = get_transient( $key );
	if ( $n ) {
		delete_transient( $key );
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $n[0] ), esc_html( $n[1] ) );
	}
}

function ncps_form_open( $action, $attrs = '' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $attrs . '>'; // phpcs:ignore
	echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( $action );
}

function ncps_guard( $action ) {
	if ( ! current_user_can( NCPS_CAP ) ) {
		wp_die( 'Bạn không có quyền thực hiện việc này.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( $action );
}

function ncps_posted_values() {
	$v = array();
	foreach ( NCPS_FIELDS as $f ) {
		$v[ $f ] = isset( $_POST['v'][ $f ] ) ? wp_unslash( $_POST['v'][ $f ] ) : ''; // phpcs:ignore -- ncps_validate làm sạch
	}
	return $v;
}

function ncps_input( $f, $value ) {
	if ( 'place' === $f ) {
		echo '<select name="v[place]">';
		foreach ( NCPS_PLACES as $p ) {
			echo '<option' . selected( $p, $value, false ) . '>' . esc_html( $p ) . '</option>';
		}
		echo '</select>';
		return;
	}
	$small = in_array( $f, array( 'cell_no', 'cell_end' ), true );
	printf( '<input name="v[%s]" value="%s" class="%s" type="%s">', esc_attr( $f ), esc_attr( $value ), $small ? 'small-text' : 'regular-text', $small ? 'number' : 'text' );
}

/* ---------- Yêu cầu cập nhật ---------- */

function ncps_screen_requests() {
	global $wpdb;
	$t = ncps_table( 'requests' );
	if ( isset( $_GET['id'] ) ) {
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", (int) $_GET['id'] ), ARRAY_A );
		if ( $r ) {
			ncps_screen_request( $r );
			return;
		}
	}
	$status = isset( $_GET['status'], NCPS_STATUSES[ $_GET['status'] ] ) ? sanitize_key( $_GET['status'] ) : 'pending';
	$paged  = max( 1, (int) ( isset( $_GET['paged'] ) ? $_GET['paged'] : 1 ) );
	$total  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE status = %s", $status ) );
	$list   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE status = %s ORDER BY id DESC LIMIT 50 OFFSET %d", $status, ( $paged - 1 ) * 50 ), ARRAY_A );

	echo '<div class="wrap"><h1>Yêu cầu cập nhật thông tin</h1>';
	ncps_notice();
	echo '<ul class="subsubsub">';
	foreach ( NCPS_STATUSES as $k => $label ) {
		printf( '<li><a href="%s"%s>%s</a>%s</li>', esc_url( ncps_admin_url( 'ncps', array( 'status' => $k ) ) ), $k === $status ? ' class="current"' : '', esc_html( $label ), 'rejected' === $k ? '' : ' | ' );
	}
	echo '</ul><table class="widefat striped"><thead><tr><th>Ngày gửi</th><th>Người trong danh sách</th><th>Nội dung đề nghị</th><th>Người gửi</th><th></th></tr></thead><tbody>';
	foreach ( $list as $r ) {
		$p    = ncps_person( $r['person_id'] );
		$what = array();
		foreach ( (array) json_decode( $r['proposed'], true ) as $f => $v ) {
			$what[] = NCPS_LABELS[ $f ] . ': ' . $v;
		}
		if ( '' !== $r['note'] ) {
			$what[] = 'Ghi chú: ' . wp_trim_words( $r['note'], 20 );
		}
		printf(
			'<tr><td>%s</td><td><strong>%s</strong><br>%s</td><td>%s</td><td>%s</td><td><a class="button" href="%s">%s</a></td></tr>',
			esc_html( mysql2date( 'd/m/Y H:i', $r['created_at'] ) ),
			esc_html( $p ? ncps_full_name( $p ) : '(không còn)' ),
			esc_html( $p ? ncps_position( $p ) : '' ),
			implode( '<br>', array_map( 'esc_html', $what ) ),
			esc_html( $r['sender_name'] ),
			esc_url( ncps_admin_url( 'ncps', array( 'id' => $r['id'] ) ) ),
			'pending' === $r['status'] ? 'Xem và duyệt' : 'Xem'
		);
	}
	if ( ! $list ) {
		echo '<tr><td colspan="5">Không có yêu cầu nào.</td></tr>';
	}
	echo '</tbody></table>';
	ncps_pager( $total, $paged );
	echo '</div>';
}

function ncps_pager( $total, $paged ) {
	$links = paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => (int) ceil( $total / 50 ) ) );
	if ( $links ) {
		echo '<div class="tablenav"><div class="tablenav-pages">' . $links . '</div></div>'; // phpcs:ignore
	}
}

function ncps_screen_request( $r ) {
	$p        = ncps_person( $r['person_id'] );
	$proposed = (array) json_decode( $r['proposed'], true );
	echo '<div class="wrap"><h1>Yêu cầu cập nhật thông tin</h1>';
	ncps_notice();
	echo '<p><a href="' . esc_url( ncps_admin_url( 'ncps' ) ) . '">← Tất cả yêu cầu</a></p>';
	echo '<h2>' . esc_html( $p ? ncps_full_name( $p ) . ' (' . ncps_position( $p ) . ')' : 'Người này không còn trong danh sách' ) . '</h2>';
	printf( '<p>Người gửi: <strong>%s</strong>, liên lạc: <strong>%s</strong>, ngày %s.</p>', esc_html( $r['sender_name'] ), esc_html( $r['sender_contact'] ), esc_html( mysql2date( 'd/m/Y H:i', $r['created_at'] ) ) );
	if ( '' !== $r['note'] ) {
		echo '<p>Ghi chú của người gửi:</p><blockquote style="background:#fff;border-left:4px solid #c3c4c7;margin:0 0 1em;padding:.8em 1em">' . nl2br( esc_html( $r['note'] ) ) . '</blockquote>';
	}

	if ( 'pending' === $r['status'] && $p ) {
		ncps_form_open( 'ncps_review' );
		echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '">';
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th></th><th>Đang hiện trên web</th><th>Người gửi đề nghị</th><th>Sẽ ghi khi duyệt (sửa được)</th></tr></thead><tbody>';
		foreach ( ncps_values( $p ) as $f => $v ) {
			$has = array_key_exists( $f, $proposed );
			echo '<tr><th scope="row">' . esc_html( NCPS_LABELS[ $f ] ) . '</th><td>' . esc_html( $v ) . '</td><td>' . ( $has ? '<strong>' . esc_html( '' === (string) $proposed[ $f ] ? '(để trống)' : $proposed[ $f ] ) . '</strong>' : '' ) . '</td><td>';
			ncps_input( $f, $has ? $proposed[ $f ] : $v );
			echo '</td></tr>';
		}
		echo '</tbody></table><p><label>Ghi chú nội bộ<br><textarea name="admin_note" rows="2" class="large-text" style="max-width:900px"></textarea></label></p>';
		echo '<p><button class="button button-primary" name="do" value="approve">Duyệt và cập nhật lên web</button> <button class="button" name="do" value="reject">Không duyệt</button></p></form>';
	} else {
		$user = get_userdata( (int) $r['reviewed_by'] );
		printf( '<p><strong>%s</strong>%s</p>', esc_html( NCPS_STATUSES[ $r['status'] ] ), $r['reviewed_at'] ? esc_html( ' lúc ' . mysql2date( 'd/m/Y H:i', $r['reviewed_at'] ) . ( $user ? ', bởi ' . $user->display_name : '' ) ) : '' );
		$changes = (array) json_decode( (string) $r['changes'], true );
		if ( $changes ) {
			echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th></th><th>Trước khi duyệt</th><th>Đã ghi</th></tr></thead><tbody>';
			foreach ( $changes as $f => $c ) {
				echo '<tr><th scope="row">' . esc_html( NCPS_LABELS[ $f ] ) . '</th><td>' . esc_html( $c[0] ) . '</td><td>' . esc_html( $c[1] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		if ( $r['admin_note'] ) {
			echo '<p>Ghi chú nội bộ: ' . esc_html( $r['admin_note'] ) . '</p>';
		}
		ncps_form_open( 'ncps_delete_request', 'onsubmit="return confirm(\'Xóa hẳn yêu cầu này cùng thông tin người gửi? Thông tin đã cập nhật trên web không đổi.\')"' );
		echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><p><button class="button button-link-delete">Xóa yêu cầu này</button></p></form>';
	}
	echo '</div>';
}

add_action(
	'admin_post_ncps_review',
	function () {
		global $wpdb;
		ncps_guard( 'ncps_review' );
		$t    = ncps_table( 'requests' );
		$id   = (int) $_POST['id'];
		$back = ncps_admin_url( 'ncps', array( 'id' => $id ) );
		$r    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A );
		$p    = $r ? ncps_person( $r['person_id'] ) : null;
		if ( ! $p || 'pending' !== $r['status'] ) {
			ncps_done( $back, 'Yêu cầu này đã được xử lý trước đó.', 'warning' );
		}
		$approve = isset( $_POST['do'] ) && 'approve' === $_POST['do'];
		$changes = array();
		if ( $approve ) {
			$new = ncps_validate( ncps_posted_values(), $p );
			if ( is_wp_error( $new ) ) {
				ncps_done( $back, $new->get_error_message(), 'error' );
			}
			foreach ( ncps_values( $p ) as $f => $v ) {
				if ( (string) $new[ $f ] !== (string) $v ) {
					$changes[ $f ] = array( $v, $new[ $f ] );
				}
			}
			if ( $changes && ! ncps_save_person( (int) $p['id'], $new ) ) {
				ncps_done( $back, 'Chưa ghi được vào cơ sở dữ liệu, xin thử lại.', 'error' );
			}
		}
		$wpdb->update(
			$t,
			array(
				'status'      => $approve ? 'approved' : 'rejected',
				'reviewed_at' => current_time( 'mysql' ),
				'reviewed_by' => get_current_user_id(),
				'changes'     => wp_json_encode( (object) $changes, JSON_UNESCAPED_UNICODE ),
				'admin_note'  => sanitize_textarea_field( wp_unslash( isset( $_POST['admin_note'] ) ? $_POST['admin_note'] : '' ) ),
			),
			array( 'id' => $id )
		);
		if ( ! $approve ) {
			$message = 'Đã đánh dấu không duyệt. Thông tin trên web giữ nguyên.';
		} else {
			$message = $changes ? 'Đã duyệt. Thông tin mới đã hiện trên web.' : 'Đã duyệt. Không có trường nào thay đổi.';
		}
		ncps_done( ncps_admin_url( 'ncps' ), $message );
	}
);

add_action(
	'admin_post_ncps_delete_request',
	function () {
		global $wpdb;
		ncps_guard( 'ncps_delete_request' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ncps_table( 'requests' ) . " WHERE id = %d AND status <> 'pending'", (int) $_POST['id'] ) );
		ncps_done( ncps_admin_url( 'ncps' ), 'Đã xóa yêu cầu.' );
	}
);

/* ---------- Danh sách ---------- */

function ncps_screen_people() {
	global $wpdb;
	if ( isset( $_GET['id'] ) ) {
		$p = (int) $_GET['id'] ? ncps_person( (int) $_GET['id'] ) : array_fill_keys( NCPS_FIELDS, '' ) + array( 'id' => 0, 'hidden' => 0 );
		if ( $p ) {
			ncps_screen_person( $p );
			return;
		}
	}
	$t      = ncps_table( 'people' );
	$q      = isset( $_GET['q'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : '';
	$hidden = ! empty( $_GET['hidden'] );
	$paged  = max( 1, (int) ( isset( $_GET['paged'] ) ? $_GET['paged'] : 1 ) );
	$where  = $wpdb->prepare( 'hidden = %d', $hidden ? 1 : 0 );
	if ( preg_match( '/^([A-Za-z0-9]+)-(\d+)$/', $q, $m ) ) {
		$where .= $wpdb->prepare( ' AND row_code = %s AND cell_no <= %d AND cell_end >= %d', strtoupper( $m[1] ), $m[2], $m[2] );
	} elseif ( '' !== $q ) {
		$like   = '%' . $wpdb->esc_like( $q ) . '%';
		$where .= $wpdb->prepare( " AND (CONCAT(saint, ' ', name) LIKE %s OR birth LIKE %s OR death LIKE %s OR row_code = %s)", $like, $like, $like, $q );
	}
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $where" ); // phpcs:ignore
	$list  = $wpdb->get_results( "SELECT * FROM $t WHERE $where ORDER BY place DESC, row_code, cell_no, id LIMIT 50 OFFSET " . ( $paged - 1 ) * 50, ARRAY_A ); // phpcs:ignore

	echo '<div class="wrap"><h1 class="wp-heading-inline">Danh sách Nhà Chờ Phục Sinh</h1> ';
	echo '<a class="page-title-action" href="' . esc_url( ncps_admin_url( 'ncps-people', array( 'id' => 0 ) ) ) . '">Thêm người</a> ';
	echo '<a class="page-title-action" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ncps_export' ), 'ncps_export' ) ) . '">Tải danh sách (CSV)</a><hr class="wp-header-end">';
	ncps_notice();
	echo '<form method="get" style="margin:1em 0"><input type="hidden" name="page" value="ncps-people"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Tên, năm hoặc mã ô như AA-18" class="regular-text"> ';
	echo '<label><input type="checkbox" name="hidden" value="1"' . checked( $hidden, true, false ) . '> Chỉ xem người đang ẩn</label> <button class="button">Tìm</button></form>';
	echo '<p>' . (int) $total . ' người.</p><table class="widefat striped"><thead><tr><th>Họ tên</th><th>Sinh</th><th>Mất</th><th>Vị trí</th><th>Nến / Hoa / Cầu nguyện</th><th></th></tr></thead><tbody>';
	foreach ( $list as $p ) {
		printf(
			'<tr><td><strong>%s</strong></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td><a class="button" href="%s">Sửa</a></td></tr>',
			esc_html( ncps_full_name( $p ) ),
			esc_html( $p['birth'] ),
			esc_html( $p['death'] ),
			esc_html( ncps_position( $p ) ),
			esc_html( implode( ' / ', ncps_totals( $p['id'] ) ) ),
			esc_url( ncps_admin_url( 'ncps-people', array( 'id' => $p['id'] ) ) )
		);
	}
	if ( ! $list ) {
		echo '<tr><td colspan="6">Không tìm thấy ai.</td></tr>';
	}
	echo '</tbody></table>';
	ncps_pager( $total, $paged );
	echo '</div>';
}

function ncps_screen_person( $p ) {
	echo '<div class="wrap"><h1>' . ( $p['id'] ? 'Sửa thông tin' : 'Thêm người' ) . '</h1>';
	ncps_notice();
	echo '<p><a href="' . esc_url( ncps_admin_url( 'ncps-people' ) ) . '">← Danh sách</a></p>';
	ncps_form_open( 'ncps_save' );
	echo '<input type="hidden" name="id" value="' . (int) $p['id'] . '"><table class="form-table">';
	foreach ( NCPS_FIELDS as $f ) {
		echo '<tr><th scope="row">' . esc_html( NCPS_LABELS[ $f ] ) . '</th><td>';
		ncps_input( $f, $p[ $f ] );
		if ( 'birth' === $f || 'death' === $f ) {
			echo '<p class="description">Ghi như 24.12.2018, 12.2018 hoặc 2018. Ngày giỗ chỉ hiện khi có đủ ngày và tháng mất.</p>';
		} elseif ( 'cell_end' === $f ) {
			echo '<p class="description">Để trống nếu chỉ một ô.</p>';
		}
		echo '</td></tr>';
	}
	echo '<tr><th scope="row">Hiển thị</th><td><label><input type="checkbox" name="hidden" value="1"' . checked( (int) $p['hidden'], 1, false ) . '> Ẩn khỏi trang công khai</label></td></tr>';
	echo '</table><p><button class="button button-primary">Lưu</button></p></form></div>';
}

add_action(
	'admin_post_ncps_save',
	function () {
		ncps_guard( 'ncps_save' );
		$id   = (int) $_POST['id'];
		$old  = $id ? ncps_person( $id ) : null;
		$back = ncps_admin_url( 'ncps-people', array( 'id' => $id ) );
		if ( $id && ! $old ) {
			ncps_done( ncps_admin_url( 'ncps-people' ), 'Không tìm thấy người này.', 'error' );
		}
		$new = ncps_validate( ncps_posted_values(), $old );
		if ( is_wp_error( $new ) ) {
			ncps_done( $back, $new->get_error_message(), 'error' );
		}
		$new['hidden'] = empty( $_POST['hidden'] ) ? 0 : 1;
		$saved         = ncps_save_person( $id, $new );
		if ( ! $saved ) {
			ncps_done( $back, 'Chưa ghi được vào cơ sở dữ liệu, xin thử lại.', 'error' );
		}
		ncps_done( ncps_admin_url( 'ncps-people', array( 'id' => $saved ) ), 'Đã lưu. Thông tin mới đã hiện trên web.' );
	}
);

add_action(
	'admin_post_ncps_export',
	function () {
		global $wpdb;
		ncps_guard( 'ncps_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="nha-cho-phuc-sinh-' . current_time( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // để Excel đọc đúng tiếng Việt
		fputcsv( $out, array( 'Khu', 'Dãy', 'Ô', 'Đến ô', 'Tên thánh', 'Họ và tên', 'Sinh', 'Mất', 'Đang ẩn', 'Khác với Excel' ), ',', '"', '\\' );
		foreach ( $wpdb->get_results( 'SELECT * FROM ' . ncps_table( 'people' ) . ' ORDER BY place DESC, row_code, cell_no, id', ARRAY_A ) as $p ) {
			$source = (array) json_decode( (string) $p['source'], true );
			$diff   = array();
			foreach ( NCPS_FIELDS as $f ) {
				if ( ! isset( $source[ $f ] ) || (string) $source[ $f ] !== (string) $p[ $f ] ) {
					$diff[] = NCPS_LABELS[ $f ];
				}
			}
			$row = array( $p['place'], $p['row_code'], $p['cell_no'], $p['cell_end'], $p['saint'], $p['name'], $p['birth'], $p['death'], (int) $p['hidden'] ? 'x' : '', $source ? implode( ', ', $diff ) : 'Thêm trên web' );
			// Không để Excel hiểu một ô chữ thành công thức.
			fputcsv( $out, array_map( function ( $v ) { return preg_match( '/^[=+\-@\t\r]/', (string) $v ) ? "'" . $v : $v; }, $row ), ',', '"', '\\' );
		}
		exit;
	}
);

/* ---------- Nhập từ Excel ---------- */

function ncps_screen_import() {
	echo '<div class="wrap"><h1>Nhập từ Excel</h1>';
	ncps_notice();
	$data = get_transient( 'ncps_import_' . get_current_user_id() );
	if ( $data && ! empty( $_GET['preview'] ) ) {
		$r = ncps_import( $data, false );
		echo '<p>Chưa ghi gì lên web. Xin xem lại các thay đổi dưới đây.</p>';
		$parts = array(
			'added'     => 'Người mới sẽ thêm',
			'changed'   => 'Sẽ đổi theo Excel',
			'conflicts' => 'Giữ nguyên trên web, vì đã sửa trên web và khác với Excel',
			'missing'   => 'Không còn trong file, vẫn giữ trên web (muốn ẩn thì vào Danh sách)',
		);
		foreach ( $parts as $k => $label ) {
			echo '<details' . ( count( $r[ $k ] ) <= 30 ? ' open' : '' ) . '><summary><strong>' . esc_html( $label ) . ': ' . count( $r[ $k ] ) . '</strong></summary><ul style="list-style:disc;margin-left:2em">';
			foreach ( $r[ $k ] as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul></details>';
		}
		ncps_form_open( 'ncps_import_apply' );
		echo '<p><button class="button button-primary">Ghi các thay đổi này lên web</button> <a class="button" href="' . esc_url( ncps_admin_url( 'ncps-import' ) ) . '">Bỏ qua</a></p></form></div>';
		return;
	}
	echo '<p>Chọn file <code>data.js</code> được tạo từ Excel. Bạn sẽ xem trước các thay đổi rồi mới ghi lên web. Những thông tin đã sửa hoặc đã duyệt trên web không bị ghi đè.</p>';
	ncps_form_open( 'ncps_import_upload', 'enctype="multipart/form-data"' );
	echo '<p><input type="file" name="file" accept=".js,.json" required> <button class="button button-primary">Xem trước</button></p></form></div>';
}

add_action(
	'admin_post_ncps_import_upload',
	function () {
		ncps_guard( 'ncps_import_upload' );
		$back = ncps_admin_url( 'ncps-import' );
		$f    = isset( $_FILES['file'] ) ? $_FILES['file'] : null; // phpcs:ignore
		if ( ! $f || UPLOAD_ERR_OK !== $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) || $f['size'] > 5 * MB_IN_BYTES ) {
			ncps_done( $back, 'Chưa nhận được file, hoặc file quá lớn.', 'error' );
		}
		$data = ncps_parse_file( file_get_contents( $f['tmp_name'] ) );
		if ( is_wp_error( $data ) ) {
			ncps_done( $back, $data->get_error_message(), 'error' );
		}
		set_transient( 'ncps_import_' . get_current_user_id(), $data, HOUR_IN_SECONDS );
		wp_safe_redirect( ncps_admin_url( 'ncps-import', array( 'preview' => 1 ) ) );
		exit;
	}
);

add_action(
	'admin_post_ncps_import_apply',
	function () {
		ncps_guard( 'ncps_import_apply' );
		$key  = 'ncps_import_' . get_current_user_id();
		$data = get_transient( $key );
		$back = ncps_admin_url( 'ncps-import' );
		if ( ! $data ) {
			ncps_done( $back, 'Bản xem trước đã hết hạn, xin chọn lại file.', 'error' );
		}
		$r = ncps_import( $data, true );
		if ( $r['failed'] ) {
			ncps_done( $back, 'Chưa ghi được vào cơ sở dữ liệu, danh sách trên web giữ nguyên.', 'error' );
		}
		delete_transient( $key );
		ncps_done( $back, sprintf( 'Đã nhập: thêm %d người, đổi %d chỗ, giữ nguyên %d chỗ đã sửa trên web.', count( $r['added'] ), count( $r['changed'] ), count( $r['conflicts'] ) ) );
	}
);

/* ---------- Trang và banner ---------- */

function ncps_screen_settings() {
	$id   = ncps_ensure_page();
	$open = 'publish' === get_post_status( $id );
	echo '<div class="wrap"><h1>Trang và banner</h1>';
	ncps_notice();
	echo '<h2>Trang</h2>';
	if ( $open ) {
		echo '<p>Trang đang công khai tại <a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html( get_permalink( $id ) ) . '</a></p>';
	} else {
		echo '<p>Trang đang là bản nháp, chỉ quản trị viên xem được. Xin xem trước rồi mới công khai.</p>';
	}
	ncps_form_open( 'ncps_publish' );
	echo '<p><a class="button" href="' . esc_url( $open ? get_permalink( $id ) : get_preview_post_link( $id ) ) . '" target="_blank">' . ( $open ? 'Mở trang' : 'Xem trước' ) . '</a> ';
	echo '<button class="button' . ( $open ? '' : ' button-primary' ) . '" name="open" value="' . ( $open ? 0 : 1 ) . '">' . ( $open ? 'Tạm đưa về bản nháp' : 'Công khai trang' ) . '</button></p></form>';

	echo '<h2>Banner</h2><p>Vào <a href="' . esc_url( admin_url( 'widgets.php' ) ) . '">Giao diện → Widget</a>, thêm <strong>Nhà Chờ Phục Sinh: banner</strong> vào cột bên phải của trang chủ, ngay dưới banner triển lãm. Hoặc chèn <code>[ncps_banner]</code> vào bất kỳ trang nào. Banner chỉ hiện khi trang đã công khai.</p>';

	echo '<h2>Báo tin khi có yêu cầu mới</h2>';
	ncps_form_open( 'ncps_settings' );
	echo '<p><label>Email nhận tin <input type="email" class="regular-text" name="notify" value="' . esc_attr( get_option( 'ncps_notify', get_option( 'admin_email' ) ) ) . '"></label> <button class="button">Lưu</button></p><p class="description">Để trống nếu không muốn nhận email.</p></form></div>';
}

add_action(
	'admin_post_ncps_publish',
	function () {
		ncps_guard( 'ncps_publish' );
		$open = ! empty( $_POST['open'] );
		$ok   = wp_update_post( array( 'ID' => ncps_ensure_page(), 'post_status' => $open ? 'publish' : 'draft' ) );
		ncps_done( ncps_admin_url( 'ncps-settings' ), ! $ok ? 'Chưa đổi được trạng thái trang.' : ( $open ? 'Trang đã công khai.' : 'Trang đã về bản nháp.' ), $ok ? 'success' : 'error' );
	}
);

add_action(
	'admin_post_ncps_settings',
	function () {
		ncps_guard( 'ncps_settings' );
		update_option( 'ncps_notify', sanitize_email( wp_unslash( isset( $_POST['notify'] ) ? $_POST['notify'] : '' ) ) );
		ncps_done( ncps_admin_url( 'ncps-settings' ), 'Đã lưu.' );
	}
);
