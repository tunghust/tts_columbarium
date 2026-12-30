<?php
/**
 * Nhập danh sách từ data.js (tạo bằng tools/build-data.ps1 từ Excel).
 *
 * Mỗi người giữ lại giá trị của lần nhập trước (cột source). Lần nhập sau so ba bên:
 *   - Excel không đổi so với lần trước  -> giữ giá trị trên web (kể cả phần đã duyệt sửa)
 *   - Excel đổi, web chưa sửa           -> lấy theo Excel
 *   - Excel đổi, web cũng đã sửa khác   -> giữ web và báo ra để quản trị viên xem
 * Người không còn trong file thì chỉ báo ra, không tự xóa.
 */

defined( 'ABSPATH' ) || exit;

/** @return array|WP_Error [ 'updated' => ..., 'rows' => [...], 'people' => [ key => cột ] ] */
function ncps_parse_file( $text ) {
	$text = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text );
	$text = preg_replace( '/^\s*window\.COLUMBARIUM\s*=\s*/', '', $text );
	$json = json_decode( rtrim( trim( $text ), ';' ), true );
	if ( ! is_array( $json ) || empty( $json['people'] ) || empty( $json['rows'] ) || ! is_array( $json['people'] ) || ! is_array( $json['rows'] ) ) {
		return new WP_Error( 'ncps_file', 'File không đúng dạng. Xin chọn file data.js được tạo từ Excel.' );
	}

	$rows   = array();
	$places = array(); // mã dãy -> khu, khi người trong file không ghi khu
	foreach ( $json['rows'] as $r ) {
		if ( empty( $r['id'] ) ) {
			return new WP_Error( 'ncps_file', 'Có dãy không có tên trong file.' );
		}
		$place = isset( $r['place'] ) ? sanitize_text_field( $r['place'] ) : NCPS_PLACES[0];
		if ( ! in_array( $place, NCPS_PLACES, true ) ) {
			return new WP_Error( 'ncps_file', 'Khu không hợp lệ trong file: ' . $place );
		}
		$id     = sanitize_text_field( $r['id'] );
		$rows[] = array(
			'id'    => $id,
			'area'  => isset( $r['area'] ) ? sanitize_text_field( $r['area'] ) : substr( $id, 0, 1 ),
			'place' => $place,
			'size'  => (int) ( isset( $r['size'] ) ? $r['size'] : 0 ),
		);
		if ( ! isset( $places[ $id ] ) ) {
			$places[ $id ] = array();
		}
		$places[ $id ][] = $place;
	}

	$people = array();
	$seen   = array();
	foreach ( $json['people'] as $p ) {
		$row = isset( $p['r'] ) ? sanitize_text_field( $p['r'] ) : '';
		if ( empty( $p['n'] ) || empty( $p['o'] ) || empty( $places[ $row ] ) ) {
			return new WP_Error( 'ncps_file', 'Có người thiếu tên hoặc vị trí trong file.' );
		}
		if ( isset( $p['place'] ) ) {
			$place = sanitize_text_field( $p['place'] );
		} elseif ( 1 === count( $places[ $row ] ) ) {
			$place = $places[ $row ][0];
		} else {
			return new WP_Error( 'ncps_file', "Dãy $row có ở cả hai khu, mà file không ghi người ở ô {$p['o']} thuộc khu nào." );
		}
		if ( ! in_array( $place, $places[ $row ], true ) ) {
			return new WP_Error( 'ncps_file', "Khu của người ở dãy $row, ô {$p['o']} không khớp với danh sách dãy." );
		}
		$get = function ( $k ) use ( $p ) {
			return isset( $p[ $k ] ) ? $p[ $k ] : '';
		};
		$no   = (int) $p['o'];
		$slot = "$place|$row|$no";
		$seen[ $slot ] = isset( $seen[ $slot ] ) ? $seen[ $slot ] + 1 : 1; // một ô có thể có nhiều người

		$people[ $slot . '|' . $seen[ $slot ] ] = array(
			'saint'    => sanitize_text_field( $get( 's' ) ),
			'name'     => sanitize_text_field( $p['n'] ),
			'birth'    => sanitize_text_field( $get( 'b' ) ),
			'birth_y'  => (int) $get( 'by' ),
			'death'    => sanitize_text_field( $get( 'd' ) ),
			'death_y'  => (int) $get( 'dy' ),
			'death_m'  => (int) $get( 'dm' ),
			'death_d'  => (int) $get( 'dd' ),
			'place'    => $place,
			'row_code' => $row,
			'cell_no'  => $no,
			'cell_end' => max( $no, (int) $get( 'e' ) ),
		);
	}
	$updated = isset( $json['updated'] ) && preg_match( '/^\d{4}-\d\d-\d\d$/', $json['updated'] ) ? $json['updated'] : current_time( 'Y-m-d' );
	return array( 'updated' => $updated, 'rows' => $rows, 'people' => $people );
}

/**
 * So sánh và (khi $apply) ghi vào cơ sở dữ liệu.
 *
 * @return array added, changed, conflicts, missing: danh sách câu mô tả; failed: số dòng không ghi được
 */
function ncps_import( $data, $apply ) {
	global $wpdb;
	$t        = ncps_table( 'people' );
	$existing = array();
	foreach ( $wpdb->get_results( "SELECT * FROM $t WHERE source_key IS NOT NULL", ARRAY_A ) as $p ) {
		$existing[ $p['source_key'] ] = $p;
	}
	// Các cột đi cùng nhau: ngày hiển thị và phần số của nó.
	$groups = array(
		'saint'    => array( 'saint' ),
		'name'     => array( 'name' ),
		'birth'    => array( 'birth', 'birth_y' ),
		'death'    => array( 'death', 'death_y', 'death_m', 'death_d' ),
		'position' => array( 'place', 'row_code', 'cell_no', 'cell_end' ),
	);
	$report = array( 'added' => array(), 'changed' => array(), 'conflicts' => array(), 'missing' => array(), 'failed' => 0 );
	$now    = current_time( 'mysql' );

	if ( $apply ) {
		$wpdb->query( 'START TRANSACTION' );
	}
	foreach ( $data['people'] as $key => $new ) {
		$source = wp_json_encode( $new, JSON_UNESCAPED_UNICODE );
		if ( ! isset( $existing[ $key ] ) ) {
			$report['added'][] = ncps_full_name( $new ) . ' (' . ncps_position( $new ) . ')';
			if ( $apply && ! $wpdb->insert( $t, $new + array( 'source_key' => $key, 'source' => $source, 'updated_at' => $now ) ) ) {
				$report['failed']++;
			}
			continue;
		}
		$cur = $existing[ $key ];
		unset( $existing[ $key ] );
		$old    = json_decode( (string) $cur['source'], true );
		$write  = array();
		$pick   = function ( $row, $cols ) {
			return array_map( 'strval', array_values( array_merge( array_flip( $cols ), array_intersect_key( (array) $row, array_flip( $cols ) ) ) ) );
		};
		foreach ( $groups as $label => $cols ) {
			$n = $pick( $new, $cols );
			$c = $pick( $cur, $cols );
			if ( $n === $pick( $old, $cols ) || $n === $c ) {
				continue;
			}
			$show = 'position' === $label
				? array( ncps_position( $cur ), ncps_position( $new ) )
				: array( $cur[ $label ], $new[ $label ] );
			$line = sprintf(
				'%s (%s): %s "%s" → "%s"',
				ncps_full_name( $cur ),
				ncps_position( $cur ),
				'position' === $label ? 'Vị trí' : NCPS_LABELS[ $label ],
				$show[0],
				$show[1]
			);
			if ( $c === $pick( $old, $cols ) ) {
				$report['changed'][] = $line;
				$write += array_intersect_key( $new, array_flip( $cols ) );
			} else {
				$report['conflicts'][] = $line;
			}
		}
		if ( $apply && $source !== $cur['source'] ) {
			$write['source']     = $source;
			$write['updated_at'] = $now;
			if ( false === $wpdb->update( $t, $write, array( 'id' => $cur['id'] ) ) ) {
				$report['failed']++;
			}
		}
	}
	foreach ( $existing as $p ) {
		if ( ! (int) $p['hidden'] ) {
			$report['missing'][] = ncps_full_name( $p ) . ' (' . ncps_position( $p ) . ')';
		}
	}

	if ( $apply ) {
		if ( $report['failed'] ) {
			$wpdb->query( 'ROLLBACK' );
			return $report;
		}
		$wpdb->query( 'COMMIT' );
		// Giữ các dãy chỉ có trên web, cập nhật các dãy có trong file.
		$rows = array();
		foreach ( array_merge( $data['rows'], ncps_rows() ) as $r ) {
			$k = $r['place'] . '|' . $r['id'];
			if ( isset( $rows[ $k ] ) ) {
				$rows[ $k ]['size'] = max( $rows[ $k ]['size'], $r['size'] );
			} else {
				$rows[ $k ] = $r;
			}
		}
		update_option( 'ncps_rows', array_values( $rows ) );
		update_option( 'ncps_updated', max( $data['updated'], (string) get_option( 'ncps_updated', '' ) ) );
	}
	return $report;
}
