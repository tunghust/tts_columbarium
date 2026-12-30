<?php
/** Bảng dữ liệu và các thao tác trên danh sách. */

defined( 'ABSPATH' ) || exit;

const NCPS_FIELDS = array( 'saint', 'name', 'birth', 'death', 'place', 'row_code', 'cell_no', 'cell_end' );
const NCPS_PLACES = array( 'Tầng hầm', 'Nhà Nguyện' );
const NCPS_LABELS = array(
	'saint'    => 'Tên thánh',
	'name'     => 'Họ và tên',
	'birth'    => 'Ngày hoặc năm sinh',
	'death'    => 'Ngày hoặc năm mất',
	'place'    => 'Khu',
	'row_code' => 'Dãy',
	'cell_no'  => 'Ô',
	'cell_end' => 'Đến ô',
);
const NCPS_REACTIONS = array(
	'nen' => 'Thắp nến',
	'hoa' => 'Dâng hoa',
	'cau' => 'Cầu nguyện',
);

function ncps_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'ncps_' . $name;
}

function ncps_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();

	// source_key + source: giá trị của lần nhập Excel gần nhất, để lần nhập sau không ghi đè phần đã sửa trên web.
	dbDelta( 'CREATE TABLE ' . ncps_table( 'people' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		source_key varchar(100) DEFAULT NULL,
		source longtext DEFAULT NULL,
		place varchar(50) NOT NULL DEFAULT '',
		row_code varchar(20) NOT NULL DEFAULT '',
		cell_no int(11) NOT NULL DEFAULT 0,
		cell_end int(11) NOT NULL DEFAULT 0,
		saint varchar(100) NOT NULL DEFAULT '',
		name varchar(190) NOT NULL DEFAULT '',
		birth varchar(50) NOT NULL DEFAULT '',
		birth_y int(11) NOT NULL DEFAULT 0,
		death varchar(50) NOT NULL DEFAULT '',
		death_y int(11) NOT NULL DEFAULT 0,
		death_m int(11) NOT NULL DEFAULT 0,
		death_d int(11) NOT NULL DEFAULT 0,
		hidden int(11) NOT NULL DEFAULT 0,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY source_key (source_key),
		KEY position (place,row_code,cell_no)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . ncps_table( 'reactions' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		person_id bigint(20) unsigned NOT NULL,
		type varchar(10) NOT NULL,
		day date NOT NULL,
		visitor char(64) NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY once_a_day (person_id,type,day,visitor)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . ncps_table( 'requests' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		person_id bigint(20) unsigned NOT NULL,
		proposed longtext NOT NULL,
		note text NOT NULL,
		sender_name varchar(190) NOT NULL DEFAULT '',
		sender_contact varchar(190) NOT NULL DEFAULT '',
		status varchar(20) NOT NULL DEFAULT 'pending',
		created_at datetime NOT NULL,
		reviewed_at datetime DEFAULT NULL,
		reviewed_by bigint(20) unsigned NOT NULL DEFAULT 0,
		changes longtext DEFAULT NULL,
		admin_note text DEFAULT NULL,
		PRIMARY KEY  (id),
		KEY status (status)
	) $c;" );

	update_option( 'ncps_db_version', NCPS_VERSION );
}

/* ---------- Ngày tháng ---------- */

/**
 * Nhận "1930", "08.1930", "24.12.2018" (dấu . / hoặc -).
 * Trả về text, y, m, d; hoặc null nếu không đọc được.
 */
function ncps_parse_date( $text ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return array( 'text' => '', 'y' => 0, 'm' => 0, 'd' => 0 );
	}
	if ( ! preg_match( '~^(?:(?:(\d{1,2})[./-])?(\d{1,2})[./-])?(\d{4})$~', preg_replace( '/\s+/', '', $text ), $m ) ) {
		return null;
	}
	$d = (int) $m[1];
	$n = (int) $m[2];
	$y = (int) $m[3];
	if ( $y < 1800 || $y > (int) current_time( 'Y' ) ) {
		return null;
	}
	if ( '' !== $m[2] && ( $n < 1 || $n > 12 ) ) {
		return null;
	}
	if ( '' !== $m[1] && ! checkdate( $n, $d, $y ) ) {
		return null;
	}
	$out = $d ? sprintf( '%02d.%02d.%d', $d, $n, $y ) : ( $n ? sprintf( '%02d.%d', $n, $y ) : (string) $y );
	return array( 'text' => $out, 'y' => $y, 'm' => $d ? $n : 0, 'd' => $d );
}

/* ---------- Danh sách ---------- */

function ncps_person( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ncps_table( 'people' ) . ' WHERE id = %d', $id ), ARRAY_A );
}

function ncps_values( $person ) {
	$v = array_intersect_key( $person, array_flip( NCPS_FIELDS ) );
	$v['cell_no']  = (int) $v['cell_no'];
	$v['cell_end'] = (int) $v['cell_end'];
	return $v;
}

/**
 * Kiểm tra các giá trị mới. $old là giá trị đang có: phần giữ nguyên không bị kiểm tra lại,
 * vì sổ có những ngày ghi thiếu mà ta giữ như cũ.
 *
 * @return array|WP_Error các cột cần ghi vào bảng people
 */
function ncps_validate( $new, $old = null ) {
	$out = array();
	foreach ( array( 'saint' => 100, 'name' => 190 ) as $f => $max ) {
		$out[ $f ] = trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( (string) $new[ $f ] ) ) );
		if ( mb_strlen( $out[ $f ] ) > $max ) {
			return new WP_Error( 'ncps_long', NCPS_LABELS[ $f ] . ' quá dài.', array( 'status' => 400 ) );
		}
	}
	if ( '' === $out['name'] ) {
		return new WP_Error( 'ncps_name', 'Xin ghi họ và tên.', array( 'status' => 400 ) );
	}

	foreach ( array( 'birth', 'death' ) as $f ) {
		$text = trim( sanitize_text_field( (string) $new[ $f ] ) );
		if ( $old && $text === $old[ $f ] ) {
			$out[ $f ]        = $old[ $f ];
			$out[ $f . '_y' ] = (int) $old[ $f . '_y' ];
			if ( 'death' === $f ) {
				$out['death_m'] = (int) $old['death_m'];
				$out['death_d'] = (int) $old['death_d'];
			}
			continue;
		}
		$p = ncps_parse_date( $text );
		if ( ! $p ) {
			return new WP_Error( 'ncps_date', NCPS_LABELS[ $f ] . ' chưa đúng. Xin ghi như 24.12.2018, 12.2018 hoặc 2018.', array( 'status' => 400 ) );
		}
		$out[ $f ]        = $p['text'];
		$out[ $f . '_y' ] = $p['y'];
		if ( 'death' === $f ) {
			$out['death_m'] = $p['m'];
			$out['death_d'] = $p['d'];
		}
	}
	$dates_changed = ! $old || $out['birth'] !== $old['birth'] || $out['death'] !== $old['death'];
	if ( $dates_changed && $out['birth_y'] && $out['death_y'] && $out['death_y'] < $out['birth_y'] ) {
		return new WP_Error( 'ncps_order', 'Năm mất đang nhỏ hơn năm sinh, xin xem lại.', array( 'status' => 400 ) );
	}

	$out['place'] = sanitize_text_field( (string) $new['place'] );
	if ( ! in_array( $out['place'], NCPS_PLACES, true ) ) {
		return new WP_Error( 'ncps_place', 'Khu không hợp lệ.', array( 'status' => 400 ) );
	}
	$out['row_code'] = strtoupper( trim( sanitize_text_field( (string) $new['row_code'] ) ) );
	if ( ! preg_match( '/^[A-Z0-9]{1,10}$/', $out['row_code'] ) && ( ! $old || $out['row_code'] !== strtoupper( $old['row_code'] ) ) ) {
		return new WP_Error( 'ncps_row', 'Tên dãy chưa đúng, ví dụ AA.', array( 'status' => 400 ) );
	}
	$out['cell_no']  = (int) $new['cell_no'];
	$out['cell_end'] = max( $out['cell_no'], (int) $new['cell_end'] );
	if ( $out['cell_no'] < 1 || $out['cell_end'] > 999 ) {
		return new WP_Error( 'ncps_cell', 'Số ô chưa đúng.', array( 'status' => 400 ) );
	}
	return $out;
}

/** Ghi (hoặc thêm) một người. $id = 0 là thêm mới. Trả về id, hoặc 0 nếu không ghi được. */
function ncps_save_person( $id, $columns ) {
	global $wpdb;
	$columns['updated_at'] = current_time( 'mysql' );
	if ( $id ) {
		$ok = false !== $wpdb->update( ncps_table( 'people' ), $columns, array( 'id' => $id ) );
	} else {
		$ok = (bool) $wpdb->insert( ncps_table( 'people' ), $columns );
		$id = (int) $wpdb->insert_id;
	}
	if ( ! $ok ) {
		return 0;
	}
	if ( isset( $columns['row_code'] ) ) {
		ncps_grow_row( $columns['place'], $columns['row_code'], $columns['cell_end'] );
	}
	update_option( 'ncps_updated', current_time( 'Y-m-d' ) );
	return $id;
}

/** Danh sách dãy: [ ['id' => 'AA', 'area' => 'A', 'place' => 'Tầng hầm', 'size' => 53], ... ] */
function ncps_rows() {
	return (array) get_option( 'ncps_rows', array() );
}

function ncps_grow_row( $place, $code, $size ) {
	$rows = ncps_rows();
	foreach ( $rows as &$r ) {
		if ( $r['place'] === $place && $r['id'] === $code ) {
			if ( $r['size'] < $size ) {
				$r['size'] = (int) $size;
				update_option( 'ncps_rows', $rows );
			}
			return;
		}
	}
	unset( $r );
	$rows[] = array( 'id' => $code, 'area' => substr( $code, 0, 1 ), 'place' => $place, 'size' => (int) $size );
	update_option( 'ncps_rows', $rows );
}

function ncps_position( $p ) {
	$cell = (int) $p['cell_end'] > (int) $p['cell_no'] ? $p['cell_no'] . '-' . $p['cell_end'] : $p['cell_no'];
	return $p['place'] . ', Dãy ' . $p['row_code'] . ', Ô ' . $cell;
}

function ncps_full_name( $p ) {
	return trim( $p['saint'] . ' ' . $p['name'] );
}

/* ---------- Tưởng nhớ ---------- */

function ncps_totals( $person_id ) {
	global $wpdb;
	$out = array_fill_keys( array_keys( NCPS_REACTIONS ), 0 );
	$sql = 'SELECT type, COUNT(*) AS n FROM ' . ncps_table( 'reactions' ) . ' WHERE person_id = %d GROUP BY type';
	foreach ( $wpdb->get_results( $wpdb->prepare( $sql, $person_id ) ) as $r ) {
		if ( isset( $out[ $r->type ] ) ) {
			$out[ $r->type ] = (int) $r->n;
		}
	}
	return $out;
}

function ncps_pending_count() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . ncps_table( 'requests' ) . " WHERE status = 'pending'" );
}
