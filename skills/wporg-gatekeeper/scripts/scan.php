<?php
/**
 * wporg-gatekeeper: static pre-submission scan for WordPress.org plugin review rules.
 *
 * Usage: php scan.php <plugin-dir> [--prefix=abcd[,efgh]] [--wp=7.1] [--max=40]
 *
 * Also flags the guideline patterns the automated pre-review emails about:
 * non-GPL / unknown licenses and obfuscation (G1, G2, G4) and locked or
 * restricted functionality (G5, G6, G9). See rules.md A5. And generic plugin
 * names that the automated naming pre-review pends (A6).
 *   --prefix  Prefixes the plugin is meant to use. If omitted, the dominant prefix is
 *             inferred the way the review team's tool does ("This plugin is using the
 *             prefix X for N element(s)"). The slug is always accepted as a prefix.
 *   --wp      Current WordPress major, for the "Tested up to" check (default 7.1).
 *   --max     Max findings printed per rule (default 40).
 *
 * Exit code: 0 = no BLOCKER findings, 1 = BLOCKER findings, 2 = bad input.
 *
 * Complements, does not replace, Plugin Check (wp plugin check) and PHPCS + WPCS.
 * Rule letters (A1, C2, ...) refer to sections of rules.md next to this skill.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 2 );
}

foreach ( array( 'T_NAME_QUALIFIED', 'T_NAME_FULLY_QUALIFIED', 'T_NAME_RELATIVE', 'T_ENUM', 'T_NULLSAFE_OBJECT_OPERATOR', 'T_FN' ) as $gk_i => $gk_c ) {
	if ( ! defined( $gk_c ) ) {
		define( $gk_c, -9000 - $gk_i );
	}
}

$opt = array(
	'prefix' => array(),
	'wp'     => '7.1',
	'max'    => 40,
);
$dir = null;
foreach ( array_slice( $argv, 1 ) as $a ) {
	if ( preg_match( '/^--(prefix|wp|max)=(.*)$/', $a, $m ) ) {
		$opt[ $m[1] ] = 'prefix' === $m[1] ? array_values( array_filter( array_map( 'trim', explode( ',', $m[2] ) ) ) ) : $m[2];
	} elseif ( null === $dir ) {
		$dir = $a;
	}
}
$root = realpath( null === $dir ? '.' : $dir );
if ( false === $root || ! is_dir( $root ) ) {
	fwrite( STDERR, "Usage: php scan.php <plugin-dir> [--prefix=abcd] [--wp=7.1] [--max=40]\n" );
	exit( 2 );
}
$slug = basename( $root );

/* ------------------------------------------------------------------ */
/* Findings + inventory                                                */
/* ------------------------------------------------------------------ */

$F     = array(
	'BLOCKER'   => array(),
	'WARN'      => array(),
	'VERIFY'    => array(),
	'PACKAGING' => array(),
);
$INV   = array(); // Names the plugin creates: kind, val, src, file, line.
$CONST = array(); // Resolved constant values: 'Class::NAME' or 'NAME' => string.
$NS    = array(); // Namespace roots => first location.
$NOPRIV = array();

function gk_add( $sev, $rule, $msg, $file = '', $line = 0, $snip = '' ) {
	global $F;
	static $seen = array();
	$key = "$sev|$rule|$file|$line";
	if ( $line && isset( $seen[ $key ] ) ) {
		return;
	}
	$seen[ $key ] = true;
	$F[ $sev ][] = array(
		'rule' => $rule,
		'msg'  => $msg,
		'file' => $file,
		'line' => $line,
		'snip' => $snip,
	);
}

function gk_reg( $kind, $val, $src, $file, $line ) {
	global $INV;
	$INV[] = compact( 'kind', 'val', 'src', 'file', 'line' );
}

/* ------------------------------------------------------------------ */
/* File walk                                                           */
/* ------------------------------------------------------------------ */

$no_descend = array( '.git', 'node_modules', '.svn', '.idea', '.vscode' );
$files      = array();
$dirs       = array();
$walk       = function ( $abs, $rel ) use ( &$walk, &$files, &$dirs, $no_descend ) {
	$h = @opendir( $abs );
	if ( ! $h ) {
		return;
	}
	while ( false !== ( $e = readdir( $h ) ) ) {
		if ( '.' === $e || '..' === $e ) {
			continue;
		}
		$a = $abs . '/' . $e;
		$r = '' === $rel ? $e : $rel . '/' . $e;
		if ( is_dir( $a ) && ! is_link( $a ) ) {
			$dirs[ $r ] = true;
			if ( ! in_array( $e, $no_descend, true ) ) {
				$walk( $a, $r );
			}
		} else {
			$files[ $r ] = $a;
		}
	}
	closedir( $h );
};
$walk( $root, '' );
ksort( $files );

function gk_is_vendor( $rel ) {
	return (bool) preg_match( '#(^|/)(vendor|vendor_prefixed|vendor-prefixed|node_modules)/#', $rel );
}
function gk_ext( $rel ) {
	return strtolower( pathinfo( $rel, PATHINFO_EXTENSION ) );
}

$php_files = array();
$js_files  = array();
$css_files = array();
foreach ( $files as $rel => $abs ) {
	if ( gk_is_vendor( $rel ) ) {
		continue;
	}
	$e = gk_ext( $rel );
	if ( 'php' === $e ) {
		$php_files[ $rel ] = $abs;
	} elseif ( in_array( $e, array( 'js', 'mjs', 'cjs', 'jsx', 'ts', 'tsx' ), true ) ) {
		$js_files[ $rel ] = $abs;
	} elseif ( 'css' === $e ) {
		$css_files[ $rel ] = $abs;
	}
}

/* ------------------------------------------------------------------ */
/* Token helpers                                                       */
/* ------------------------------------------------------------------ */

function gk_tid( $t ) {
	return is_array( $t ) ? $t[0] : $t;
}
function gk_tval( $t ) {
	return is_array( $t ) ? $t[1] : $t;
}
function gk_skip( $t ) {
	return is_array( $t ) && in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
}
function gk_sig( array $toks, $i, $dir = 1 ) {
	$n = count( $toks );
	for ( $j = $i + $dir; $j >= 0 && $j < $n; $j += $dir ) {
		if ( ! gk_skip( $toks[ $j ] ) ) {
			return $j;
		}
	}
	return -1;
}
function gk_unquote( $s ) {
	$q = $s[0];
	$s = substr( $s, 1, -1 );
	return "'" === $q ? str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $s ) : stripcslashes( $s );
}
function gk_short( $name ) {
	$name = ltrim( $name, '\\' );
	$p    = strrpos( $name, '\\' );
	return false === $p ? $name : substr( $name, $p + 1 );
}

/** Split call arguments: returns array( array of token-index lists, close index ). */
function gk_args( array $toks, $open ) {
	$depth = 0;
	$args  = array();
	$cur   = array();
	$n     = count( $toks );
	for ( $j = $open; $j < $n; $j++ ) {
		$v  = gk_tval( $toks[ $j ] );
		$id = gk_tid( $toks[ $j ] );
		if ( '(' === $v || '[' === $v || '{' === $v || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
			$depth++;
			if ( 1 === $depth ) {
				continue;
			}
		} elseif ( ')' === $v || ']' === $v || '}' === $v ) {
			$depth--;
			if ( 0 === $depth ) {
				if ( $cur ) {
					$args[] = $cur;
				}
				return array( $args, $j );
			}
		} elseif ( ',' === $v && 1 === $depth ) {
			$args[] = $cur;
			$cur    = array();
			continue;
		}
		$cur[] = $j;
	}
	return array( $args, $n - 1 );
}

function gk_src( array $toks, array $idxs ) {
	$s = '';
	foreach ( $idxs as $j ) {
		$s .= gk_tval( $toks[ $j ] );
	}
	return trim( preg_replace( '/\s+/', ' ', $s ) );
}

/** Evaluate one argument to a string; unknown parts become '{?}'. */
function gk_eval( array $toks, array $idxs, $class ) {
	$sig = array();
	foreach ( $idxs as $j ) {
		if ( ! gk_skip( $toks[ $j ] ) ) {
			$sig[] = $j;
		}
	}
	$groups = array();
	$g      = array();
	$depth  = 0;
	foreach ( $sig as $j ) {
		$v = gk_tval( $toks[ $j ] );
		if ( in_array( $v, array( '(', '[', '{' ), true ) ) {
			$depth++;
		} elseif ( in_array( $v, array( ')', ']', '}' ), true ) ) {
			$depth--;
		}
		if ( '.' === $v && 0 === $depth ) {
			$groups[] = $g;
			$g        = array();
			continue;
		}
		$g[] = $j;
	}
	$groups[] = $g;
	$val      = '';
	foreach ( $groups as $grp ) {
		$p    = gk_piece( $toks, $grp, $class );
		$val .= null === $p ? '{?}' : $p;
	}
	return $val;
}

function gk_piece( array $toks, array $g, $class ) {
	global $CONST;
	$n = count( $g );
	if ( 0 === $n ) {
		return null;
	}
	$t0 = $toks[ $g[0] ];
	if ( 1 === $n ) {
		$id = gk_tid( $t0 );
		if ( T_CONSTANT_ENCAPSED_STRING === $id ) {
			return gk_unquote( $t0[1] );
		}
		if ( T_LNUMBER === $id ) {
			return $t0[1];
		}
		if ( in_array( $id, array( T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED ), true ) ) {
			$s = gk_short( $t0[1] );
			return isset( $CONST[ $s ] ) ? $CONST[ $s ] : null;
		}
		return null;
	}
	if ( 3 === $n && T_DOUBLE_COLON === gk_tid( $toks[ $g[1] ] ) && preg_match( '/^[A-Za-z_]\w*$/', gk_tval( $toks[ $g[2] ] ) ) ) {
		$cls = gk_tval( $t0 );
		$cn  = gk_tval( $toks[ $g[2] ] );
		if ( in_array( strtolower( $cls ), array( 'self', 'static' ), true ) ) {
			$cls = $class;
		}
		$key = gk_short( $cls ) . '::' . $cn;
		return isset( $CONST[ $key ] ) ? $CONST[ $key ] : null;
	}
	if ( '"' === gk_tval( $t0 ) ) {
		$lead = '';
		for ( $k = 1; $k < $n; $k++ ) {
			$t = $toks[ $g[ $k ] ];
			if ( is_array( $t ) && T_ENCAPSED_AND_WHITESPACE === $t[0] ) {
				$lead .= $t[1];
			} else {
				break;
			}
		}
		return $lead . '{?}';
	}
	return null;
}

/** Same text with comments blanked (line numbers preserved). */
function gk_code_only( array $toks ) {
	$out = '';
	foreach ( $toks as $t ) {
		if ( is_array( $t ) && ( T_COMMENT === $t[0] || T_DOC_COMMENT === $t[0] ) ) {
			$nl   = substr_count( $t[1], "\n" );
			$out .= $nl ? str_repeat( "\n", $nl ) : ' ';
			continue;
		}
		$out .= gk_tval( $t );
	}
	return $out;
}

/** Comments blanked AND string / inline-HTML contents blanked (same length): for function-call rules. */
function gk_bare( array $toks ) {
	$out = '';
	foreach ( $toks as $t ) {
		if ( is_array( $t ) ) {
			if ( T_COMMENT === $t[0] || T_DOC_COMMENT === $t[0] ) {
				$nl   = substr_count( $t[1], "\n" );
				$out .= $nl ? str_repeat( "\n", $nl ) : ' ';
				continue;
			}
			if ( T_CONSTANT_ENCAPSED_STRING === $t[0] ) {
				$out .= $t[1][0] . preg_replace( '/[^\n]/', ' ', substr( $t[1], 1, -1 ) ) . substr( $t[1], -1 );
				continue;
			}
			if ( T_ENCAPSED_AND_WHITESPACE === $t[0] || T_INLINE_HTML === $t[0] ) {
				$out .= preg_replace( '/[^\n]/', ' ', $t[1] );
				continue;
			}
		}
		$out .= gk_tval( $t );
	}
	return $out;
}

function gk_line_at( $text, $offset ) {
	return substr_count( substr( $text, 0, $offset ), "\n" ) + 1;
}

/* ------------------------------------------------------------------ */
/* Pass 1: constants                                                   */
/* ------------------------------------------------------------------ */

$TOK = array();
foreach ( $php_files as $rel => $abs ) {
	$src         = (string) file_get_contents( $abs );
	$TOK[ $rel ] = @token_get_all( $src );
	$toks        = $TOK[ $rel ];
	$n           = count( $toks );
	$depth       = 0;
	$cstack      = array();
	$pending     = null;
	for ( $i = 0; $i < $n; $i++ ) {
		$id = gk_tid( $toks[ $i ] );
		$v  = gk_tval( $toks[ $i ] );
		if ( in_array( $id, array( T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM ), true ) ) {
			$p = gk_sig( $toks, $i, -1 );
			if ( $p >= 0 && T_DOUBLE_COLON === gk_tid( $toks[ $p ] ) ) {
				continue;
			}
			$k       = gk_sig( $toks, $i );
			$pending = ( $k > 0 && T_STRING === gk_tid( $toks[ $k ] ) ) ? gk_tval( $toks[ $k ] ) : '{anon}';
		} elseif ( '{' === $v || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
			$depth++;
			if ( null !== $pending ) {
				$cstack[] = array( $pending, $depth );
				$pending  = null;
			}
		} elseif ( '}' === $v ) {
			if ( $cstack && end( $cstack )[1] === $depth ) {
				array_pop( $cstack );
			}
			$depth--;
		} elseif ( T_CONST === $id ) {
			$stmt = '';
			for ( $j = $i + 1; $j < $n && ';' !== gk_tval( $toks[ $j ] ); $j++ ) {
				$stmt .= gk_tval( $toks[ $j ] );
			}
			if ( preg_match_all( '/([A-Za-z_]\w*)\s*=\s*([\'"])((?:\\\\.|(?!\2).)*)\2/s', $stmt, $mm, PREG_SET_ORDER ) ) {
				foreach ( $mm as $m1 ) {
					$key           = $cstack ? end( $cstack )[0] . '::' . $m1[1] : $m1[1];
					$CONST[ $key ] = stripcslashes( $m1[3] );
				}
			}
		}
	}
	if ( preg_match_all( '/\bdefine\s*\(\s*([\'"])([A-Za-z_]\w*)\1\s*,\s*([\'"])((?:\\\\.|(?!\3).)*)\3\s*\)/', $src, $mm, PREG_SET_ORDER ) ) {
		foreach ( $mm as $m1 ) {
			$CONST[ $m1[2] ] = stripcslashes( $m1[4] );
		}
	}
}

/* ------------------------------------------------------------------ */
/* Pass 2: structure, registrations, gettext, ob_start, REST           */
/* ------------------------------------------------------------------ */

$admin_pages = array( 'add_options_page', 'add_management_page', 'add_theme_page', 'add_users_page', 'add_dashboard_page', 'add_posts_page', 'add_media_page', 'add_pages_page', 'add_comments_page', 'add_plugins_page', 'add_links_page' );
$REG         = array(
	'add_option'               => array( array( 0, 'option' ) ),
	'update_option'            => array( array( 0, 'option' ) ),
	'add_site_option'          => array( array( 0, 'option' ) ),
	'update_site_option'       => array( array( 0, 'option' ) ),
	'register_setting'         => array( array( 0, 'settings group' ), array( 1, 'option' ) ),
	'add_menu_page'            => array( array( 3, 'admin page slug' ) ),
	'add_submenu_page'         => array( array( 4, 'admin page slug' ) ),
	'add_shortcode'            => array( array( 0, 'shortcode' ) ),
	'register_post_type'       => array( array( 0, 'post type' ) ),
	'register_taxonomy'        => array( array( 0, 'taxonomy' ) ),
	'register_rest_route'      => array( array( 0, 'REST namespace' ) ),
	'set_transient'            => array( array( 0, 'transient' ) ),
	'set_site_transient'       => array( array( 0, 'transient' ) ),
	'update_post_meta'         => array( array( 1, 'meta key' ) ),
	'add_post_meta'            => array( array( 1, 'meta key' ) ),
	'update_user_meta'         => array( array( 1, 'meta key' ) ),
	'add_user_meta'            => array( array( 1, 'meta key' ) ),
	'update_term_meta'         => array( array( 1, 'meta key' ) ),
	'add_term_meta'            => array( array( 1, 'meta key' ) ),
	'update_comment_meta'      => array( array( 1, 'meta key' ) ),
	'register_post_meta'       => array( array( 1, 'meta key' ) ),
	'register_term_meta'       => array( array( 1, 'meta key' ) ),
	'register_meta'            => array( array( 1, 'meta key' ) ),
	'wp_schedule_event'        => array( array( 2, 'cron hook' ) ),
	'wp_schedule_single_event' => array( array( 1, 'cron hook' ) ),
	'do_action'                => array( array( 0, 'custom hook' ) ),
	'apply_filters'            => array( array( 0, 'custom hook' ) ),
	'do_action_ref_array'      => array( array( 0, 'custom hook' ) ),
	'apply_filters_ref_array'  => array( array( 0, 'custom hook' ) ),
	'wp_register_script'       => array( array( 0, 'script/style handle' ) ),
	'wp_register_style'        => array( array( 0, 'script/style handle' ) ),
	'wp_enqueue_script'        => array( array( 0, 'script/style handle', 'needs_src' ) ),
	'wp_enqueue_style'         => array( array( 0, 'script/style handle', 'needs_src' ) ),
	'wp_localize_script'       => array( array( 1, 'JS global object' ) ),
	'wp_create_nonce'          => array( array( 0, 'nonce action' ) ),
	'wp_nonce_field'           => array( array( 0, 'nonce action' ) ),
	'check_admin_referer'      => array( array( 0, 'nonce action' ) ),
	'check_ajax_referer'       => array( array( 0, 'nonce action' ) ),
	'wp_verify_nonce'          => array( array( 1, 'nonce action' ) ),
	'define'                   => array( array( 0, 'constant' ) ),
	'add_image_size'           => array( array( 0, 'image size' ) ),
	'add_role'                 => array( array( 0, 'role' ) ),
	'setcookie'                => array( array( 0, 'cookie' ) ),
);
foreach ( $admin_pages as $fn ) {
	$REG[ $fn ] = array( array( 3, 'admin page slug' ) );
}
$METHOD_REG = array(
	'update_meta_data' => array( array( 0, 'meta key' ) ),
	'add_meta_data'    => array( array( 0, 'meta key' ) ),
);
$GETTEXT    = array(
	'__'         => array( array( 0 ), 1 ),
	'_e'         => array( array( 0 ), 1 ),
	'_x'         => array( array( 0, 1 ), 2 ),
	'_ex'        => array( array( 0, 1 ), 2 ),
	'_n'         => array( array( 0, 1 ), 3 ),
	'_nx'        => array( array( 0, 1, 3 ), 4 ),
	'_n_noop'    => array( array( 0, 1 ), 2 ),
	'_nx_noop'   => array( array( 0, 1, 2 ), 3 ),
	'esc_html__' => array( array( 0 ), 1 ),
	'esc_html_e' => array( array( 0 ), 1 ),
	'esc_html_x' => array( array( 0, 1 ), 2 ),
	'esc_attr__' => array( array( 0 ), 1 ),
	'esc_attr_e' => array( array( 0 ), 1 ),
	'esc_attr_x' => array( array( 0, 1 ), 2 ),
);
$ob_closers = array( 'ob_get_clean', 'ob_end_clean', 'ob_end_flush', 'ob_get_flush' );

function gk_line_text( $rel, $line ) {
	global $files;
	static $cache = array();
	if ( ! isset( $cache[ $rel ] ) ) {
		$cache[ $rel ] = explode( "\n", (string) file_get_contents( $files[ $rel ] ) );
	}
	$t = isset( $cache[ $rel ][ $line - 1 ] ) ? trim( $cache[ $rel ][ $line - 1 ] ) : '';
	return strlen( $t ) > 170 ? substr( $t, 0, 167 ) . '...' : $t;
}

function gk_ob_close_scope( array $f, $rel ) {
	foreach ( $f['ob'] as $o ) {
		$snip = gk_line_text( $rel, $o[0] );
		if ( count( $f['ob'] ) > $f['close'] ) {
			gk_add( 'BLOCKER', 'A3 unclosed ob_start', 'ob_start() has no matching ob_get_clean()/ob_end_*() in the same function scope. This exact issue was flagged on ShieldXen.', $rel, $o[0], $snip );
		} else {
			gk_add( 'VERIFY', 'A3 ob_start scope', 'Paired in the same function. Make sure no return, exit, exception or hook can skip the close.', $rel, $o[0], $snip );
		}
		if ( $o[1] ) {
			gk_add( 'WARN', 'A3 output-rewrite buffer', 'ob_start() with a callback rewrites whole-page output. Use the core template enhancement output buffer (WP 6.9+) instead.', $rel, $o[0], $snip );
		}
	}
}

foreach ( $php_files as $rel => $abs ) {
	$toks  = $TOK[ $rel ];
	$n     = count( $toks );
	$L     = array();
	$cur   = 1;
	foreach ( $toks as $i => $t ) {
		$L[ $i ] = $cur;
		$cur    += substr_count( gk_tval( $t ), "\n" );
	}
	$ns         = '';
	$depth      = 0;
	$cstack     = array();
	$pending_c  = null;
	$pending_fn = false;
	$fstack     = array();

	for ( $i = 0; $i < $n; $i++ ) {
		$t  = $toks[ $i ];
		$id = gk_tid( $t );
		$v  = gk_tval( $t );

		if ( T_OPEN_TAG_WITH_ECHO === $id || ( T_OPEN_TAG === $id && '<?' === trim( $v ) ) || ( T_INLINE_HTML === $id && preg_match( '/<\?(?!xml|php)/i', $v ) ) ) {
			gk_add( 'BLOCKER', 'D short open tag', 'Short open tags (<? or <?=) are not allowed. Use <?php.', $rel, $L[ $i ], gk_line_text( $rel, $L[ $i ] ) );
		}

		if ( T_NAMESPACE === $id ) {
			$k = gk_sig( $toks, $i );
			if ( $k > 0 && in_array( gk_tid( $toks[ $k ] ), array( T_STRING, T_NAME_QUALIFIED ), true ) ) {
				$ns   = gk_tval( $toks[ $k ] );
				$rootseg = explode( '\\', $ns )[0];
				if ( ! isset( $NS[ $rootseg ] ) ) {
					$NS[ $rootseg ] = array( $rel, $L[ $i ] );
				}
			}
			continue;
		}

		if ( in_array( $id, array( T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM ), true ) ) {
			$p = gk_sig( $toks, $i, -1 );
			if ( $p >= 0 && T_DOUBLE_COLON === gk_tid( $toks[ $p ] ) ) {
				continue;
			}
			$k = gk_sig( $toks, $i );
			if ( $k > 0 && T_STRING === gk_tid( $toks[ $k ] ) && ! ( $p >= 0 && T_NEW === gk_tid( $toks[ $p ] ) ) ) {
				$pending_c = gk_tval( $toks[ $k ] );
				if ( '' === $ns ) {
					gk_reg( 'class (global namespace)', $pending_c, $pending_c, $rel, $L[ $i ] );
				}
			} else {
				$pending_c = '{anon}';
			}
			continue;
		}

		if ( '{' === $v || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
			$depth++;
			if ( null !== $pending_c ) {
				$cstack[]  = array( $pending_c, $depth );
				$pending_c = null;
			}
			if ( $pending_fn ) {
				$fstack[]   = array(
					'depth' => $depth,
					'ob'    => array(),
					'close' => 0,
				);
				$pending_fn = false;
			}
			continue;
		}
		if ( '}' === $v ) {
			if ( $fstack && end( $fstack )['depth'] === $depth ) {
				gk_ob_close_scope( array_pop( $fstack ), $rel );
			}
			if ( $cstack && end( $cstack )[1] === $depth ) {
				array_pop( $cstack );
			}
			$depth--;
			continue;
		}
		if ( ';' === $v && $pending_fn ) {
			$pending_fn = false;
			continue;
		}

		if ( T_FUNCTION === $id ) {
			$pending_fn = true;
			$k          = gk_sig( $toks, $i );
			if ( $k > 0 && '&' === gk_tval( $toks[ $k ] ) ) {
				$k = gk_sig( $toks, $k );
			}
			if ( $k > 0 && T_STRING === gk_tid( $toks[ $k ] ) && ! $cstack && null === $pending_c && '' === $ns ) {
				$fname = gk_tval( $toks[ $k ] );
				gk_reg( 'function (global)', $fname, $fname, $rel, $L[ $i ] );
				if ( preg_match( '/^(__|_|wp_)/i', $fname ) ) {
					gk_add( 'BLOCKER', 'A1 reserved prefix', "Global function '$fname' starts with __, _ or wp_, which are reserved for WordPress.", $rel, $L[ $i ], gk_line_text( $rel, $L[ $i ] ) );
				}
			}
			continue;
		}

		if ( T_GLOBAL === $id && ! in_array( gk_tval( $toks[ max( 0, gk_sig( $toks, $i, -1 ) ) ] ), array( '::', '->', '?->' ), true ) ) {
			for ( $j = $i + 1; $j < $n && ';' !== gk_tval( $toks[ $j ] ); $j++ ) {
				if ( T_VARIABLE === gk_tid( $toks[ $j ] ) ) {
					$gv = ltrim( gk_tval( $toks[ $j ] ), '$' );
					if ( ! in_array( $gv, array( 'wpdb', 'post', 'wp_query', 'pagenow', 'typenow', 'current_screen', 'wp_version', 'wp_filesystem', 'product', 'woocommerce', 'wp', 'wp_rewrite', 'wp_roles', 'menu', 'submenu', 'hook_suffix', 'plugin_page', 'wp_scripts', 'wp_styles', 'wp_meta_boxes', 'wp_locale', 'current_user', 'blog_id', 'is_IE', 'wp_admin_bar', 'wp_embed', 'shortcode_tags', 'wp_filter', 'wp_settings_errors', 'allowedposttags', 'comment', 'authordata', 'page', 'pages', 'more', 'numpages', 'multipage', 'id' ), true ) ) {
						gk_reg( 'global variable', $gv, '$' . $gv, $rel, $L[ $i ] );
					}
				}
			}
			continue;
		}

		if ( T_CONST === $id && ! $cstack && '' === $ns ) {
			$stmt = '';
			for ( $j = $i + 1; $j < $n && ';' !== gk_tval( $toks[ $j ] ); $j++ ) {
				$stmt .= gk_tval( $toks[ $j ] );
			}
			if ( preg_match_all( '/([A-Za-z_]\w*)\s*=/', $stmt, $mm ) ) {
				foreach ( $mm[1] as $cn ) {
					gk_reg( 'constant', $cn, $cn, $rel, $L[ $i ] );
				}
			}
			continue;
		}

		if ( ! in_array( $id, array( T_STRING, T_NAME_FULLY_QUALIFIED ), true ) ) {
			continue;
		}
		$k = gk_sig( $toks, $i );
		if ( $k < 0 || '(' !== gk_tval( $toks[ $k ] ) ) {
			continue;
		}
		$p   = gk_sig( $toks, $i, -1 );
		$pid = $p >= 0 ? gk_tid( $toks[ $p ] ) : null;
		if ( in_array( $pid, array( T_FUNCTION, T_NEW, T_CONST ), true ) ) {
			continue;
		}
		$name   = strtolower( ltrim( $v, '\\' ) );
		$line   = $L[ $i ];
		$class  = $cstack ? end( $cstack )[0] : '';
		$method = in_array( $pid, array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NULLSAFE_OBJECT_OPERATOR ), true );

		if ( $method ) {
			if ( isset( $METHOD_REG[ $name ] ) ) {
				list( $args ) = gk_args( $toks, $k );
				foreach ( $METHOD_REG[ $name ] as $spec ) {
					if ( isset( $args[ $spec[0] ] ) ) {
						gk_reg( $spec[1], gk_eval( $toks, $args[ $spec[0] ], $class ), gk_src( $toks, $args[ $spec[0] ] ), $rel, $line );
					}
				}
			}
			continue;
		}

		if ( 'ob_start' === $name ) {
			list( $args ) = gk_args( $toks, $k );
			if ( $fstack ) {
				$fstack[ count( $fstack ) - 1 ]['ob'][] = array( $line, count( $args ) > 0 );
			} else {
				gk_add( 'BLOCKER', 'A3 unclosed ob_start', 'ob_start() runs at file level, outside any function, so it can never be closed in the same scope.', $rel, $line, gk_line_text( $rel, $line ) );
			}
		} elseif ( in_array( $name, $ob_closers, true ) && $fstack ) {
			$fstack[ count( $fstack ) - 1 ]['close']++;
		}

		if ( isset( $REG[ $name ] ) ) {
			list( $args ) = gk_args( $toks, $k );
			foreach ( $REG[ $name ] as $spec ) {
				if ( isset( $spec[2] ) && 'needs_src' === $spec[2] && count( $args ) < 2 ) {
					continue;
				}
				if ( ! isset( $args[ $spec[0] ] ) ) {
					continue;
				}
				$val = gk_eval( $toks, $args[ $spec[0] ], $class );
				if ( 'settings group' === $spec[1] && in_array( $val, array( 'general', 'discussion', 'media', 'reading', 'writing', 'options', 'permalink', 'privacy' ), true ) ) {
					continue;
				}
				gk_reg( $spec[1], $val, gk_src( $toks, $args[ $spec[0] ] ), $rel, $line );
			}
			if ( 'register_rest_route' === $name ) {
				$a2 = isset( $args[2] ) ? gk_src( $toks, $args[2] ) : '';
				if ( '' === $a2 ) {
					gk_add( 'BLOCKER', 'C6 REST permission', 'register_rest_route() has no args array, so it has no permission_callback.', $rel, $line, gk_line_text( $rel, $line ) );
				} elseif ( '$' === $a2[0] ) {
					gk_add( 'VERIFY', 'C6 REST permission', 'Route args come from a variable. Confirm every route has a real permission_callback.', $rel, $line, gk_line_text( $rel, $line ) );
				} else {
					$methods = preg_match_all( '/[\'"]methods[\'"]\s*=>/', $a2 );
					$perms   = preg_match_all( '/[\'"]permission_callback[\'"]\s*=>/', $a2 );
					if ( $perms < max( 1, $methods ) ) {
						gk_add( 'BLOCKER', 'C6 REST permission', 'At least one REST route is missing permission_callback.', $rel, $line, gk_line_text( $rel, $line ) );
					}
					if ( false !== stripos( $a2, '__return_true' ) ) {
						gk_add( 'VERIFY', 'C6 REST public', 'permission_callback is __return_true. Fine for intentionally public endpoints (the review email says so), but the reviewer will ask: keep a code comment saying why it is public and what protects it (order key, rate limit, spam check), and say it in the reply.', $rel, $line, gk_line_text( $rel, $line ) );
					}
					if ( preg_match( '/[\'"]permission_callback[\'"]\s*=>\s*(?:\$this|self|static|parent|\\\\?[A-Z][\w\\\\]*)\s*(?:->|::)\s*\w+\s*\(/', $a2 ) ) {
						gk_add( 'WARN', 'A7 REST permission hidden', 'permission_callback is the result of a helper call, so the reviewer tool cannot see a capability check. Shaped Funnel 1.0.0 had 28 routes flagged for $this->permission( self::ROUTE ). Write the check where the route is registered: static fn() => current_user_can( \'cap\' ) (it may still call your helper with that result).', $rel, $line, gk_line_text( $rel, $line ) );
					}
				}
			}
		}

		if ( 'add_action' === $name || 'add_filter' === $name ) {
			list( $args ) = gk_args( $toks, $k );
			if ( isset( $args[0] ) ) {
				$hook = gk_eval( $toks, $args[0], $class );
				if ( in_array( $hook, array( 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices', 'wp_dashboard_setup' ), true ) ) {
					gk_add( 'VERIFY', 'G11 admin notice', "Hooks '$hook'. Guideline 11 (flagged by the automated pre-review on Shaped Funnel): show it only on your own screens or where it is relevant, for users with the capability, dismissible, and gone once resolved. No upsell nags.", $rel, $line, gk_line_text( $rel, $line ) );
				}
				if ( preg_match( '/^(wp_ajax_nopriv_|wp_ajax_|admin_post_nopriv_|admin_post_)(.*)$/', $hook, $hm ) ) {
					gk_reg( 'AJAX/admin-post action', $hm[2], gk_src( $toks, $args[0] ), $rel, $line );
					if ( false !== strpos( $hm[1], 'nopriv' ) ) {
						$NOPRIV[] = array( $rel, $line, $hook );
					}
				}
			}
		}

		if ( 'register_block_type' === $name ) {
			list( $args ) = gk_args( $toks, $k );
			if ( isset( $args[0] ) ) {
				$bn = gk_eval( $toks, $args[0], $class );
				if ( 0 !== strpos( $bn, '{?}' ) && false !== strpos( $bn, '/' ) && ! preg_match( '#^[./]#', $bn ) ) {
					gk_reg( 'block namespace', strstr( $bn, '/', true ), $bn, $rel, $line );
				}
			}
		}

		if ( isset( $GETTEXT[ $name ] ) ) {
			list( $args )        = gk_args( $toks, $k );
			list( $texts, $dom ) = $GETTEXT[ $name ];
			foreach ( $texts as $ti ) {
				if ( isset( $args[ $ti ] ) && false !== strpos( gk_eval( $toks, $args[ $ti ], '' ), '{?}' ) ) {
					gk_add( 'BLOCKER', 'D i18n variable', "$name() text/context must be a literal string, not a variable or constant.", $rel, $line, gk_line_text( $rel, $line ) );
					break;
				}
			}
			if ( ! isset( $args[ $dom ] ) ) {
				gk_add( 'BLOCKER', 'D i18n domain', "$name() is missing the text domain ('$GLOBALS[slug]').", $rel, $line, gk_line_text( $rel, $line ) );
			} else {
				$src_dom = gk_src( $toks, $args[ $dom ] );
				$d       = gk_eval( $toks, $args[ $dom ], '' );
				if ( ! preg_match( '/^[\'"]/', $src_dom ) ) {
					gk_add( 'BLOCKER', 'D i18n domain', "$name() text domain must be the literal string '$GLOBALS[slug]', not $src_dom.", $rel, $line, gk_line_text( $rel, $line ) );
				} elseif ( $d !== $GLOBALS['slug'] ) {
					gk_add( 'BLOCKER', 'D i18n domain', "$name() text domain '$d' must equal the slug '$GLOBALS[slug]'.", $rel, $line, gk_line_text( $rel, $line ) );
				}
			}
		}
	}
}

/* ------------------------------------------------------------------ */
/* Pass 3: regex red flags (PHP code with comments stripped)           */
/* ------------------------------------------------------------------ */

$CDN = '#https?://(?:ajax\.googleapis\.com|cdnjs\.cloudflare\.com|cdn\.jsdelivr\.net|unpkg\.com|code\.jquery\.com|(?:maxcdn|stackpath|netdna)\.bootstrapcdn\.com|cdn\.datatables\.net|(?:use|kit|ka-f)\.fontawesome\.com|cdn\.tailwindcss\.com|esm\.sh|cdn\.skypack\.dev|cdn\.ckeditor\.com|cdn\.tiny\.cloud|polyfill\.io)#i';

$PHP_RULES = array(
	array( 'BLOCKER', 'C4 unfiltered uploads', '/\bALLOW_UNFILTERED_UPLOADS\b/', 'Never use or reference ALLOW_UNFILTERED_UPLOADS, not even in a conditional.' ),
	array( 'BLOCKER', 'C4 move_uploaded_file', '/\bmove_uploaded_file\s*\(/', 'Use wp_handle_upload() or media_handle_upload().' ),
	array( 'BLOCKER', 'C2 heredoc/nowdoc', '/<<<\s*[\'"]?[A-Za-z_]/', 'HEREDOC/NOWDOC are not allowed because sniffers cannot check escaping inside them.' ),
	array( 'BLOCKER', 'D timezone', '/\bdate_default_timezone_set\s*\(/', 'Never change the default timezone. WordPress expects UTC.' ),
	array( 'BLOCKER', 'D error_reporting', '/\berror_reporting\s*\(/', 'Do not set error_reporting(), because it affects the whole site.' ),
	array( 'VERIFY', 'D ini_set', '/\bini_set\s*\(/', 'Never change PHP settings globally (on init or in a constructor). Acceptable only when scoped to the one function that needs it and restored afterwards.' ),
	array( 'VERIFY', 'D set_time_limit', '/\bset_time_limit\s*\(/', 'Changes a PHP setting. Keep it scoped to a long-running task.' ),
	array( 'BLOCKER', 'C5 core bootstrap', '/\b(?:require|include)(?:_once)?\b[^;]*wp-(?:load|config|blog-header)\.php/', 'Never load wp-load.php or wp-config.php directly. Use admin-ajax, admin-post or the REST API.' ),
	array( 'BLOCKER', 'D cURL', '/\bcurl_(?:init|exec|setopt|setopt_array|multi_\w+)\s*\(/', 'Use the WordPress HTTP API (wp_remote_get/post). Use the http_api_curl hook for cURL options.' ),
	array( 'BLOCKER', 'D update checker', '/\b(?:pre_set_site_transient_update_plugins|site_transient_update_plugins|plugins_api)\b/', 'No custom update checker and no interfering with core updates. WordPress.org hosts updates.' ),
	array( 'VERIFY', 'D (de)activating plugins', '/\b(?:activate_plugin|activate_plugins|deactivate_plugins)\s*\(/', 'Never (de)activate other plugins. Deactivating yourself is OK only when a dependency is missing.' ),
	array( 'BLOCKER', 'G4 eval', '/(?<![\w>:$])eval\s*\(|\bcreate_function\s*\(/', 'eval() and create_function() are not allowed.' ),
	array( 'VERIFY', 'G4 obfuscation', '/\b(?:base64_decode|gzinflate|gzuncompress|str_rot13)\s*\(/', 'Looks like obfuscation unless clearly justified. Code must be human-readable.' ),
	array( 'WARN', 'WPCS extract', '/\bextract\s*\(/', 'extract() hides variables from review. WPCS flags it.' ),
	array( 'BLOCKER', 'C2 unescaped _e', '/(?<![\w>:$])_ex?\s*\(/', 'Use esc_html_e() or esc_attr_e(). For _ex(), use echo esc_html( _x( ... ) ).' ),
	array( 'BLOCKER', 'C2 echo gettext', '/\b(?:echo|print)\s*\(?\s*(?:__|_x|_n|_nx)\s*\(/', 'Escape translations: use esc_html__(), esc_attr__(), or esc_html( __() ).' ),
	array( 'BLOCKER', 'C2 echo esc_url_raw', '/\b(?:echo|print)\b[^;]*\besc_url_raw\s*\(/', 'esc_url_raw() is a sanitizer. Use esc_url() for output.' ),
	array( 'WARN', 'C2 json_encode', '/(?<![\w>:$])json_encode\s*\(/', 'Use wp_json_encode().' ),
	array( 'VERIFY', 'C1 filter_input', '/\bfilter_(?:input|var)(?:_array)?\s*\(/', 'Must pass a sanitizing FILTER_* constant. FILTER_DEFAULT does not sanitize.' ),
	array( 'BLOCKER', 'C1 whole superglobal', '/\$_(?:POST|GET|REQUEST|COOKIE|FILES)\b(?!\s*\[)/', 'Never process a whole superglobal. Read only the keys you need.' ),
	array( 'BLOCKER', 'C1 raw nonce', '/\bwp_verify_nonce\s*\(\s*\$_/', 'Sanitize the nonce: wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[...] ) ), ... ).' ),
	array( 'VERIFY', 'A2 file write', '/(?<![\w$])(?:file_put_contents|fwrite|fputs|touch|mkdir|wp_mkdir_p|copy|rename|tempnam|symlink|chmod)\s*\(|->\s*(?:put_contents|mkdir|copy|move)\s*\(|\bfopen\s*\([^;]*,\s*[\'"][waxc]/', 'File write: allowed only under wp_upload_dir()/<slug>/ (protected if private), or a wp_tempnam() file deleted after use. Never the plugin dir, core dirs, the wp-content root, or a .php file.' ),
	array( 'WARN', 'A4 hard-coded paths', '/[\'"][^\'"\n]*wp-content\/|ABSPATH\s*\.\s*[\'"]wp-content|\bWP_PLUGIN_(?:DIR|URL)\b|\bWP_CONTENT_(?:DIR|URL)\b|\bPLUGINDIR\b/', 'Resolve paths with plugin_dir_path(), plugins_url(), wp_upload_dir(), content_url(), and so on.' ),
	array( 'BLOCKER', 'D remote file_get_contents', '/\bfile_get_contents\s*\(\s*[\'"]https?:/', 'Use wp_remote_get().' ),
	array( 'WARN', 'D raw script/style tag', '/<script(?=[\s>])(?![^>]*type=\\\\?[\'"](?:text\/template|text\/html|application\/(?:ld\+)?json)\\\\?[\'"])|<style(?=[\s>])|<link\b[^>]*rel=\\\\?[\'"]stylesheet/i', 'Enqueue assets: wp_enqueue_script/style, wp_add_inline_script/style.' ),
	array( 'VERIFY', 'G8 iframe', '/<iframe\b[^>]*\ssrc=/i', 'Iframes that pull remote pages into the admin are not allowed. Use APIs.' ),
	array( 'VERIFY', 'G7 external request', '/\bwp_(?:safe_)?remote_(?:get|post|head|request)\s*\(|\bdownload_url\s*\(/', 'External call: document it in the readme "External services" section (what, when, what data, ToS, privacy). It needs opt-in if it sends user or site data.' ),
	array( 'BLOCKER', 'D remote CDN asset', $CDN, 'Assets must be bundled locally. No CDN for JS or CSS.' ),
	array( 'BLOCKER', 'A7 direct mysqli', '/(?<![\w>:$])mysqli?_[a-z_]+\s*\(/i', 'Direct mysqli_*/mysql_* call. Flagged as "Unsafe SQL calls" on Shaped Funnel (mysqli_errno($dbh)). Use $wpdb only: $wpdb->prepare(), $wpdb->last_error.' ),
	array( 'WARN', 'A7 ABSPATH as a path', '/(?<![\'"\w])ABSPATH\b(?!\s*\.\s*[\'"](?:wp-admin\/includes|wp-includes)\/)(?!\s*\.\s*WPINC\b)/', 'ABSPATH used to locate or compare paths. Shaped Funnel was flagged for array( ABSPATH, WP_CONTENT_DIR ) in a temp-dir check: use wp_upload_dir()/<slug>/ (protected) or get_temp_dir()/wp_tempnam(), and delete the file after use. require_once ABSPATH . \'wp-admin/includes/...\' is fine.' ),
	array( 'BLOCKER', 'A7 custom code', '/[\'"](?:_?[a-z0-9]+_)?custom[_-]?(?:css|js|javascript|scripts?|php|code|html)[\'"]|\bclass\s+Custom_?Code\b|[\'"](?:_?[a-z0-9]+_)?(?:header|footer|head|body)[_-](?:scripts?|code|html)[\'"]|[\'"](?:_?[a-z0-9]+_)?tracking[_-]?(?:code|script)[\'"]/i', 'Setting or meta that looks like user-supplied custom CSS/JS/PHP/HTML. WordPress.org no longer allows saving arbitrary custom CSS, JavaScript or PHP (Shaped Funnel 1.0.0: CustomCode, "CSS filtering does not prevent arbitrary CSS"). Remove it; ask for values (a colour, an ID) and generate the code.' ),
	array( 'VERIFY', 'A7 inline code from settings', '/\bwp_add_inline_(?:script|style)\s*\([^;]*\b(?:get_option|get_post_meta|get_theme_mod|get_user_meta|get_term_meta|get_metadata)\s*\(/', 'Inline script/style built straight from a stored value. If the stored value is user-written code, this is the "arbitrary custom CSS/JS" pattern (A7). Generated CSS from validated values is fine.' ),
	array( 'WARN', 'A7 tracking service', '#graph\.facebook\.com|connect\.facebook\.net|\bfbq\s*\(|googletagmanager\.com|google-analytics\.com|\bgtag\s*\(|analytics\.tiktok\.com|\bttq\.(?:track|page)|snap\.licdn\.com|\bclarity\.ms|static\.hotjar\.com|api\.mixpanel\.com|api\.segment\.io|posthog\.com|plausible\.io|api\.amplitude\.com#i', 'Ad or analytics service (pixel / Conversions API / GA). Sending visitor data needs explicit visitor consent before dispatch, off by default, and no setting may bypass consent (Shaped Funnel: Meta Conversions API with "Consent Handling: Off"). Google Analytics in wp-admin is never allowed, even opt-in. List it under External services.' ),
	array( 'VERIFY', 'D Google Fonts', '#https?://fonts\.(?:googleapis|gstatic)\.com#i', 'Allowed (GPL fonts), but it is an external call. Disclose it in the readme, or better, bundle the fonts locally.' ),
);

$TEXT_RULES    = array( 'C4 unfiltered uploads', 'C5 core bootstrap', 'D update checker', 'A4 hard-coded paths', 'D remote file_get_contents', 'D raw script/style tag', 'G8 iframe', 'D remote CDN asset', 'D Google Fonts', 'A7 ABSPATH as a path', 'A7 custom code', 'A7 tracking service' );
$external_hits = 0;
foreach ( $php_files as $rel => $abs ) {
	$code = gk_code_only( $TOK[ $rel ] );
	$bare = gk_bare( $TOK[ $rel ] );
	foreach ( $PHP_RULES as $r ) {
		$hay = in_array( $r[1], $TEXT_RULES, true ) ? $code : $bare;
		if ( ! preg_match_all( $r[2], $hay, $mm, PREG_OFFSET_CAPTURE ) ) {
			continue;
		}
		foreach ( $mm[0] as $hit ) {
			$off  = $hit[1];
			$line = gk_line_at( $hay, $off );
			$snip = gk_line_text( $rel, $line );
			$sev  = $r[0];
			$msg  = $r[3];
			if ( 'C1 whole superglobal' === $r[1] && preg_match( '/(?:isset|empty|count)\s*\(\s*$/', substr( $hay, max( 0, $off - 20 ), min( 20, $off ) ) ) ) {
				continue;
			}
			if ( 'A7 custom code' === $r[1] && preg_match( '/retired|legacy|deprecat|migrat|upgrade|unset|strip/i', $rel . ' ' . $snip ) ) {
				$sev = 'VERIFY';
				$msg = 'Custom-code key in what looks like retired or migration code. Fine if it is only stripped and never stored or printed.';
			}
			if ( 'C1 filter_input' === $r[1] && preg_match( '/FILTER_(?:SANITIZE|VALIDATE)_/', $snip ) && ! preg_match( '/FILTER_(?:DEFAULT|UNSAFE_RAW)/', $snip ) ) {
				continue;
			}
			$ctx = $snip . ' ' . gk_line_text( $rel, $line - 1 ) . ' ' . gk_line_text( $rel, $line - 2 ) . ' ' . gk_line_text( $rel, $line - 3 );
			$ctx_code = '';
			for ( $back = 0; $back <= 3; $back++ ) {
				// Comments out: a phpcs:ignore naming WordPress.PHP.* is not a .php file.
				$ctx_code .= ' ' . preg_replace( '#(?<![:\'"\w])//.*$|(?<![\'"\w])\#.*$|/\*.*?(?:\*/|$)|^\s*\*.*$#', '', gk_line_text( $rel, $line - $back ) );
			}
			if ( 'A2 file write' === $r[1] && preg_match( '/\.php\b|<\?php/i', $ctx_code ) ) {
				$sev = 'BLOCKER';
				$msg = 'Writes a .php file. Never write executable PHP anywhere, not even temporarily or opt-in (this was the ShieldXen rejection).';
			}
			if ( in_array( $r[1], array( 'G7 external request', 'D remote CDN asset', 'D Google Fonts' ), true ) ) {
				$external_hits++;
			}
			gk_add( $sev, $r[1], $msg, $rel, $line, $snip );
		}
	}
	// A7: a PHP string literal that holds PHP source (an index.php guard written to uploads).
	foreach ( $TOK[ $rel ] as $t ) {
		if ( is_array( $t ) && in_array( $t[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE ), true ) && false !== stripos( $t[1], '<?php' ) ) {
			gk_add( 'WARN', 'A7 PHP source written', 'A string holding PHP source. If it is written to disk (e.g. a "Silence is golden" index.php guard in uploads), that is writing a PHP file, which reviewers reject. Use an empty index.html plus .htaccess instead.', $rel, $t[2], gk_line_text( $rel, $t[2] ) );
		}
	}
	if ( preg_match_all( '/\$wpdb->(?:base_)?prefix\s*\.\s*([\'"])([^\'"]+)\1/', $code, $mm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
		foreach ( $mm as $m1 ) {
			gk_reg( 'DB table', $m1[2][0], $m1[0][0], $rel, gk_line_at( $code, $m1[0][1] ) );
		}
	}
	if ( preg_match_all( '/if\s*\(\s*!\s*(function_exists|class_exists)\s*\(\s*[\'"]?\\\\?([\w\\\\]+?)[\'"]?(?:::class)?\s*(?:,\s*\w+\s*)?\)\s*\)\s*(?:\{|:)?\s*(?:(?:final|abstract)\s+)?(function|class)\s+(\w+)/i', $code, $mm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
		foreach ( $mm as $m1 ) {
			if ( 0 === strcasecmp( gk_short( $m1[2][0] ), $m1[4][0] ) ) {
				$ln = gk_line_at( $code, $m1[0][1] );
				gk_add( 'WARN', 'A1 function_exists wrapper', 'Your own function or class is wrapped in function_exists/class_exists. If another plugin loads first, yours silently breaks. Use this only for shared libraries.', $rel, $ln, gk_line_text( $rel, $ln ) );
			}
		}
	}
	$head = substr( $code, 0, 4000 );
	if ( preg_match( '/^\s*<\?php\s+return\b/', $head ) ) {
		$head = 'ABSPATH';
	}
	if ( ! preg_match( '/\bABSPATH\b|\bWPINC\b|\bWP_UNINSTALL_PLUGIN\b/', $head ) && preg_match( '/\S/', preg_replace( '/^<\?php/', '', $head ) ) ) {
		gk_add( 'WARN', 'C5 direct access', "No ABSPATH guard near the top. Add: if ( ! defined( 'ABSPATH' ) ) { exit; }", $rel, 1, gk_line_text( $rel, 1 ) );
	}
}

/* JS / CSS */
foreach ( $js_files + $css_files as $rel => $abs ) {
	$src = (string) file_get_contents( $abs );
	if ( preg_match_all( $CDN, $src, $mm, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $mm[0] as $hit ) {
			gk_add( 'BLOCKER', 'D remote CDN asset', 'Load nothing from CDNs. Bundle the asset locally.', $rel, gk_line_at( $src, $hit[1] ), $hit[0] );
			$external_hits++;
		}
	}
	if ( preg_match_all( '#https?://fonts\.(?:googleapis|gstatic)\.com#i', $src, $mm, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $mm[0] as $hit ) {
			gk_add( 'VERIFY', 'D Google Fonts', 'External font call. Disclose it in the readme, or bundle the fonts locally.', $rel, gk_line_at( $src, $hit[1] ), $hit[0] );
			$external_hits++;
		}
	}
	$is_min = (bool) preg_match( '/\.min\.(js|css)$/', $rel ) || preg_match( '#(^|/)build/#', $rel );
	if ( ! $is_min && preg_match( '/\.(m?jsx?|tsx?)$/', $rel ) ) {
		if ( preg_match_all( '/\b(?:__|_x|_n|_nx)\(\s*(?:([\'"])(?:\\\\.|(?!\1).)*\1\s*,\s*){1,4}([\'"])([^\'"]*)\2\s*\)/', $src, $mm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( $mm as $m1 ) {
				if ( $m1[3][0] !== $slug ) {
					gk_add( 'BLOCKER', 'D i18n domain (JS)', "JS text domain '{$m1[3][0]}' must equal the slug '$slug'.", $rel, gk_line_at( $src, $m1[0][1] ), substr( $m1[0][0], 0, 160 ) );
				}
			}
		}
		if ( preg_match_all( '/\bcustom_?(?:css|js|javascript|scripts?|code|html)\b(?![\'"]?\s*:\s*false)/i', $src, $mm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $mm[0] as $hit ) {
				gk_add( preg_match( '/retired|legacy|deprecat|migrat/i', $rel ) ? 'VERIFY' : 'WARN', 'A7 custom code (JS)', 'Custom CSS/JS/code field in the UI. Saving arbitrary custom CSS or JavaScript is no longer allowed (A7). Block supports customCSS: false is fine.', $rel, gk_line_at( $src, $hit[1] ), $hit[0] );
			}
		}
		if ( preg_match_all( '#graph\.facebook\.com|connect\.facebook\.net|\bfbq\s*\(|googletagmanager\.com|google-analytics\.com|\bgtag\s*\(|analytics\.tiktok\.com|\bttq\.(?:track|page)#i', $src, $mm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $mm[0] as $hit ) {
				gk_add( 'WARN', 'A7 tracking service', 'Ad or analytics pixel in JS. Needs explicit visitor consent before it fires, off by default, with no setting that bypasses consent (A7).', $rel, gk_line_at( $src, $hit[1] ), $hit[0] );
				$external_hits++;
			}
		}
		if ( preg_match_all( '/(?<![\w.$])eval\s*\(|new\s+Function\s*\(/', $src, $mm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $mm[0] as $hit ) {
				gk_add( 'VERIFY', 'G4 JS eval', 'eval / new Function in JS. Remove it unless it is unavoidable.', $rel, gk_line_at( $src, $hit[1] ), $hit[0] );
			}
		}
	}
}

/* A7: PHP libraries that can clash with another plugin's copy (Shaped Funnel: src/Offers/Adapters/Stripe.php). */
$LIBS = '/^(?:stripe|stripeclient|phpmailer|smtp|pop3|parsedown|parsedownextra|mustache|twig|tcpdf|fpdf|fpdi|dompdf|mpdf|simplexlsx|simplexlsxgen|phpexcel|phpspreadsheet|spyc|requests|carbon|guzzle|mobile_detect|mobiledetect|jwt|firebasejwt|qrcode|qrlib|htmlpurifier|simple_html_dom|simplehtmldom|parsecsv|plates|pimple|monolog|predis|aws|paypal|braintree|square|mollie|twilio|mailchimp|sendgrid|oauth|oauth2|tgm-plugin-activation|class-tgm-plugin-activation|cmb2|acf|redux|freemius|action-scheduler|wp-background-process|wp-async-request)(?:\.class)?\.php$/i';
foreach ( $php_files as $rel => $abs ) {
	$base = basename( $rel );
	if ( preg_match( $LIBS, $base ) ) {
		$has_ns = (bool) preg_match( '/^\s*namespace\s+[A-Za-z]/m', (string) file_get_contents( $abs ) );
		gk_add( $has_ns ? 'VERIFY' : 'WARN', 'A7 library conflict', ( $has_ns ? 'Namespaced file' : 'Un-namespaced file' ) . " named after a well-known library ($base). The automated pre-review flagged src/Offers/Adapters/Stripe.php on Shaped Funnel as 'PHP libraries that might conflict'. If it is a bundled copy, load it with Composer and prefix it (Strauss, Mozart, PHP-Scoper); if it is your own adapter, rename it (StripeGateway.php) and keep it in your namespace.", $rel, 1 );
	}
}
$vendor_php = array_filter( array_keys( $files ), static function ( $r ) {
	return (bool) preg_match( '#(^|/)vendor/(?!composer/|autoload\.php)[^/]+/.+\.php$#', $r );
} );
if ( $vendor_php ) {
	$cj = isset( $files['composer.json'] ) ? (string) file_get_contents( $files['composer.json'] ) : '';
	if ( ! preg_match( '/strauss|mozart|php-scoper|humbug\/php-scoper/i', $cj ) ) {
		gk_add( 'WARN', 'A7 library conflict', count( $vendor_php ) . ' PHP files ship in vendor/ without namespace prefixing. Another plugin can load a different version of the same library first. Prefix them with Strauss, Mozart or PHP-Scoper (vendor-prefixed/), or guard with class_exists() if the library is stable.', 'vendor/', 0 );
	}
}

foreach ( $NOPRIV as $np ) {
	gk_add( 'VERIFY', 'C6 nopriv handler', "Public AJAX/admin-post handler '{$np[2]}'. Make sure it exposes nothing privileged, and check nonce and capability where relevant.", $np[0], $np[1], gk_line_text( $np[0], $np[1] ) );
}

/* block.json namespaces */
foreach ( $files as $rel => $abs ) {
	if ( 'block.json' === basename( $rel ) && ! gk_is_vendor( $rel ) ) {
		$j = json_decode( (string) file_get_contents( $abs ), true );
		if ( is_array( $j ) && ! empty( $j['name'] ) && false !== strpos( $j['name'], '/' ) ) {
			gk_reg( 'block namespace', strstr( $j['name'], '/', true ), $j['name'], $rel, 1 );
			if ( in_array( strtolower( strstr( $j['name'], '/', true ) ), array( 'core', 'wordpress', 'wp', 'woocommerce' ), true ) ) {
				gk_add( 'BLOCKER', 'BLOCK reserved namespace', "Block name '{$j['name']}' uses a reserved or other project's namespace.", $rel, 1 );
			}
		}
	}
}

/* ------------------------------------------------------------------ */
/* Prefix analysis (A1)                                                */
/* ------------------------------------------------------------------ */

function gk_norm( $s ) {
	return str_replace( '-', '_', ltrim( strtolower( $s ), '_\\' ) );
}
$slug_norm = gk_norm( $slug );
$counts    = array();
foreach ( $INV as $e ) {
	if ( 0 === strpos( $e['val'], '{?}' ) || '' === $e['val'] ) {
		continue;
	}
	$first = preg_split( '#[_/\\\\.:\s]+#', gk_norm( $e['val'] ) )[0];
	if ( strlen( $first ) >= 2 ) {
		$counts[ $first ] = ( isset( $counts[ $first ] ) ? $counts[ $first ] : 0 ) + 1;
	}
}
arsort( $counts );
$dominant = $counts ? array_keys( $counts )[0] : '';
$accepted = $opt['prefix'] ? array_map( 'gk_norm', $opt['prefix'] ) : ( '' !== $dominant ? array( $dominant ) : array() );
foreach ( $accepted as $ap ) {
	if ( strlen( rtrim( $ap, '_' ) ) < 4 ) {
		gk_add( 'BLOCKER', 'A1 prefix too short', "Prefix '$ap' is shorter than 4 characters. The review email requires at least 4.", '', 0 );
	}
}
$accepted[] = $slug_norm;
$accepted   = array_values( array_unique( array_map(
	function ( $p ) {
		return rtrim( $p, '_' );
	},
	$accepted
) ) );

$outliers = array();
$dynamic  = array();
foreach ( $INV as $e ) {
	if ( 0 === strpos( $e['val'], '{?}' ) ) {
		$dynamic[] = $e;
		continue;
	}
	$nv = gk_norm( $e['val'] );
	$ok = 'nonce action' === $e['kind'] && ( in_array( $e['val'], array( 'wp_rest', 'updates', 'bulk-plugins', 'wc_store_api' ), true ) || preg_match( '/^woocommerce-/', $e['val'] ) );
	// WooCommerce / Action Scheduler tables the plugin reads are theirs, not names it creates.
	if ( 'DB table' === $e['kind'] && preg_match( '/^(?:woocommerce_|wc_|actionscheduler_)/', $e['val'] ) ) {
		$ok = true;
	}
	foreach ( $accepted as $ap ) {
		if ( '' !== $ap && 0 === strpos( $nv, $ap ) ) {
			$ok = true;
			break;
		}
	}
	if ( ! $ok ) {
		$outliers[] = $e;
	}
}
foreach ( $outliers as $e ) {
	$sev = 'custom hook' === $e['kind'] ? 'VERIFY' : ( 'nonce action' === $e['kind'] ? 'WARN' : 'BLOCKER' );
	$msg = "Unprefixed {$e['kind']}: '{$e['val']}'. The reviewer tool flags names that don't use the plugin's prefix (this is how 'pmc-settings' failed).";
	if ( 'custom hook' === $e['kind'] ) {
		$msg .= ' Ignore if this is a core or WooCommerce hook you are triggering.';
	}
	gk_add( $sev, 'A1 prefix outlier', $msg, $e['file'], $e['line'], gk_line_text( $e['file'], $e['line'] ) );
}
$generic_ns = array( 'app', 'plugin', 'plugins', 'src', 'inc', 'includes', 'core', 'admin', 'main', 'lib', 'libs', 'classes', 'common', 'frontend', 'public', 'api', 'helpers', 'utils' );
foreach ( $NS as $nsr => $loc ) {
	if ( strlen( $nsr ) < 4 || in_array( strtolower( $nsr ), $generic_ns, true ) ) {
		gk_add( 'BLOCKER', 'A1 namespace', "Namespace root '$nsr' is too short or generic. Use a vendor/plugin-specific root.", $loc[0], $loc[1], gk_line_text( $loc[0], $loc[1] ) );
	}
}

/* ------------------------------------------------------------------ */
/* Headers + readme (F)                                                */
/* ------------------------------------------------------------------ */

function gk_headers( $text, array $keys ) {
	$out = array();
	foreach ( $keys as $k ) {
		if ( preg_match( '/^[ \t\/*#@]*' . preg_quote( $k, '/' ) . ':(.*)$/mi', $text, $m ) ) {
			$out[ $k ] = trim( preg_replace( '/\s*(?:\*\/|\?>).*$/', '', $m[1] ) );
		}
	}
	return $out;
}
function gk_lic( $s ) {
	$s = strtolower( $s );
	$s = str_replace( array( 'gnu general public license', 'general public license', 'version ', 'v2.0', '2.0', ' or later', '-or-later', '+' ), array( 'gpl', 'gpl', 'v', 'v2', '2', '+', '+', '+' ), $s );
	return str_replace( 'gplv', 'gpl', preg_replace( '/[^a-z0-9+]/', '', $s ) );
}

$main = $root . '/' . $slug . '.php';
$H    = array();
if ( ! is_file( $main ) ) {
	gk_add( 'BLOCKER', 'F main file', "Main file must be named after the folder/slug: $slug.php", '', 0 );
} else {
	$H = gk_headers( (string) file_get_contents( $main, false, null, 0, 8192 ), array( 'Plugin Name', 'Version', 'Requires at least', 'Requires PHP', 'Text Domain', 'License', 'License URI', 'Requires Plugins', 'Domain Path', 'Author' ) );
	foreach ( array( 'Plugin Name', 'Version', 'License', 'Text Domain', 'Requires at least', 'Requires PHP' ) as $k ) {
		if ( empty( $H[ $k ] ) ) {
			gk_add( in_array( $k, array( 'Plugin Name', 'Version', 'License' ), true ) ? 'BLOCKER' : 'WARN', 'F plugin header', "Main file header '$k' is missing.", $slug . '.php', 0 );
		}
	}
	if ( ! empty( $H['Text Domain'] ) && $H['Text Domain'] !== $slug ) {
		gk_add( 'BLOCKER', 'F text domain', "Header Text Domain '{$H['Text Domain']}' must equal the slug '$slug'.", $slug . '.php', 0 );
	}
	if ( ! empty( $H['Requires PHP'] ) && version_compare( $H['Requires PHP'], '7.4', '<' ) ) {
		gk_add( 'WARN', 'B5 PHP minimum', "Requires PHP {$H['Requires PHP']} is below 7.4. WordPress 7.0 dropped PHP 7.2 and 7.3.", $slug . '.php', 0 );
	}
	if ( ! empty( $H['Domain Path'] ) && ! is_dir( $root . '/' . trim( $H['Domain Path'], '/' ) ) ) {
		gk_add( 'WARN', 'F Domain Path', "Domain Path '{$H['Domain Path']}' does not exist.", $slug . '.php', 0 );
	}
	$name1 = strtolower( preg_split( '/[\s\-]+/', isset( $H['Plugin Name'] ) ? $H['Plugin Name'] : '' )[0] );
	$slug1 = strtolower( explode( '-', $slug )[0] );
	$tm    = array( 'wordpress', 'woocommerce', 'woo', 'wc', 'elementor', 'gutenberg', 'jetpack', 'yoast', 'akismet', 'google', 'gmail', 'youtube', 'facebook', 'meta', 'instagram', 'whatsapp', 'twitter', 'tiktok', 'linkedin', 'pinterest', 'amazon', 'aws', 'apple', 'microsoft', 'stripe', 'paypal', 'shopify', 'mailchimp', 'hubspot', 'salesforce', 'zapier', 'slack', 'discord', 'telegram', 'openai', 'chatgpt', 'gpt', 'claude', 'anthropic', 'gemini', 'cloudflare', 'divi', 'acf', 'wpml', 'bbpress', 'buddypress', 'ebay', 'etsy', 'dropbox', 'zoom', 'twilio', 'square', 'klarna', 'razorpay', 'contact', 'cf7' );
	foreach ( array( 'Plugin Name' => $name1, 'slug' => $slug1 ) as $what => $w ) {
		if ( in_array( $w, $tm, true ) && 'contact' !== $w ) {
			gk_add( 'BLOCKER', 'G17 trademark', "$what starts with '$w', which is another brand's name. Use 'X for Brand' instead.", '', 0 );
		}
	}
	if ( false !== strpos( $slug, 'wordpress' ) ) {
		gk_add( 'BLOCKER', 'G17 trademark', "The slug contains 'wordpress'.", '', 0 );
	}
	$mainsrc = (string) file_get_contents( $main, false, null, 0, 8192 );
	$uses_wc = (bool) preg_match( '/^[ \t\/*#@]*WC (?:requires at least|tested up to):/mi', $mainsrc ) || false !== stripos( isset( $H['Plugin Name'] ) ? $H['Plugin Name'] : '', 'woocommerce' );
	if ( $uses_wc && empty( $H['Requires Plugins'] ) ) {
		gk_add( 'WARN', 'D Requires Plugins', "The code uses WooCommerce but the header has no 'Requires Plugins: woocommerce' (if it is a hard dependency).", $slug . '.php', 0 );
	}
}
foreach ( $php_files as $rel => $abs ) {
	if ( $rel !== $slug . '.php' && preg_match( '/^[ \t\/*#@]*Plugin Name:/mi', (string) file_get_contents( $abs, false, null, 0, 8192 ) ) ) {
		gk_add( 'BLOCKER', 'F duplicate header', "A plugin header must exist only in the main file. Found one in $rel.", $rel, 0 );
	}
}

$readme = is_file( $root . '/readme.txt' ) ? (string) file_get_contents( $root . '/readme.txt' ) : null;
$R      = array();
if ( null === $readme ) {
	gk_add( 'BLOCKER', 'F readme', 'readme.txt is missing. A readme.md alone is not accepted.', '', 0 );
} else {
	$top = preg_split( '/^==\s*[^=]/m', $readme )[0];
	$R   = gk_headers( $top, array( 'Contributors', 'Tags', 'Requires at least', 'Tested up to', 'Requires PHP', 'Stable tag', 'License', 'License URI' ) );
	foreach ( array( 'Contributors', 'Tested up to', 'Stable tag', 'License' ) as $k ) {
		if ( empty( $R[ $k ] ) ) {
			gk_add( 'BLOCKER', 'F readme header', "readme.txt header '$k' is missing.", 'readme.txt', 0 );
		}
	}
	if ( ! empty( $R['Stable tag'] ) ) {
		if ( 'trunk' === strtolower( $R['Stable tag'] ) ) {
			gk_add( 'BLOCKER', 'F stable tag', "Stable tag must not be 'trunk'.", 'readme.txt', 0 );
		} elseif ( ! empty( $H['Version'] ) && $R['Stable tag'] !== $H['Version'] ) {
			gk_add( 'BLOCKER', 'F stable tag', "Stable tag {$R['Stable tag']} does not match header Version {$H['Version']}.", 'readme.txt', 0 );
		}
	}
	if ( ! empty( $R['License'] ) && ! empty( $H['License'] ) && gk_lic( $R['License'] ) !== gk_lic( $H['License'] ) ) {
		gk_add( 'BLOCKER', 'F license mismatch', "The readme License '{$R['License']}' differs from the header License '{$H['License']}'.", 'readme.txt', 0 );
	}
	foreach ( array( 'Requires at least', 'Requires PHP' ) as $k ) {
		if ( ! empty( $R[ $k ] ) && ! empty( $H[ $k ] ) && $R[ $k ] !== $H[ $k ] ) {
			gk_add( 'WARN', 'F header mismatch', "'$k' differs: readme {$R[$k]} vs header {$H[$k]}.", 'readme.txt', 0 );
		}
	}
	if ( ! empty( $R['Tags'] ) ) {
		$tags = array_filter( array_map( 'trim', explode( ',', $R['Tags'] ) ) );
		if ( count( $tags ) > 5 ) {
			gk_add( 'BLOCKER', 'G12 tags', 'More than 5 tags (' . count( $tags ) . '). That counts as spam.', 'readme.txt', 0 );
		}
	}
	if ( ! empty( $R['Tested up to'] ) && version_compare( implode( '.', array_slice( explode( '.', $R['Tested up to'] ), 0, 2 ) ), $opt['wp'], '<' ) ) {
		gk_add( 'WARN', 'B4 tested up to', "Tested up to {$R['Tested up to']} is behind the current WordPress {$opt['wp']}.", 'readme.txt', 0 );
	}
	$after = preg_replace( '/^.*?\R\R/s', '', $top, 1 );
	foreach ( preg_split( '/\R/', $after ) as $ln ) {
		$ln = trim( $ln );
		if ( '' === $ln || preg_match( '/^[A-Za-z ]+:\s/', $ln ) || 0 === strpos( $ln, '===' ) ) {
			continue;
		}
		if ( strlen( $ln ) > 150 ) {
			gk_add( 'WARN', 'F short description', 'The short description is ' . strlen( $ln ) . ' characters. Keep it at 150 or fewer.', 'readme.txt', 0, substr( $ln, 0, 120 ) . '...' );
		}
		break;
	}
	if ( $external_hits > 0 && ! preg_match( '/^==\s*(?:External services?|Third[- ]party services?|External Services and Privacy|Privacy)\b[^=]*==/mi', $readme ) ) {
		gk_add( 'BLOCKER', 'G7 external services', "The code calls external services, but readme.txt has no '== External services ==' section (what, when, what data, ToS and privacy links).", 'readme.txt', 0 );
	}
	if ( preg_match( '/\b(?:gdpr|ccpa|ada|wcag)[- ]compliant\b|guarantee[sd]? (?:legal )?compliance/i', $readme ) ) {
		gk_add( 'VERIFY', 'G9 compliance claim', 'The readme seems to claim the plugin makes a site legally compliant. That is not allowed.', 'readme.txt', 0 );
	}
}

/* ------------------------------------------------------------------ */
/* Name and slug distinctiveness (A6)                                  */
/* ------------------------------------------------------------------ */

/*
 * The automated naming pre-review (Review ID "AUTOPREREVIEW TRM ...") pends
 * names built only from generic, descriptive words, such as "Hotspot Product
 * Explorer". A word counts as distinctive when it is the author's brand, or a
 * coined word: not in the system word list, not a generic tech term, not a
 * trademark, and not two common words joined together.
 */

/**
 * The system word list, lower-cased (macOS and most Linux systems ship one).
 *
 * @return array<string,bool> Empty when no list is available.
 */
function gk_dict() {
	static $dict = null;
	if ( null === $dict ) {
		$dict = array();
		foreach ( array( '/usr/share/dict/words', '/usr/dict/words' ) as $f ) {
			if ( is_readable( $f ) ) {
				foreach ( (array) file( $f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $w ) {
					$dict[ strtolower( trim( $w ) ) ] = true;
				}
				break;
			}
		}
	}
	return $dict;
}

/**
 * Generic product and tech words that old word lists do not hold.
 *
 * @return array<string,int>
 */
function gk_generic_terms() {
	static $g = null;
	if ( null === $g ) {
		$g = array_flip( array( 'ai', 'ajax', 'api', 'app', 'addon', 'admin', 'analytics', 'auto', 'backend', 'backup', 'blog', 'block', 'bot', 'builder', 'cache', 'captcha', 'cart', 'carousel', 'chat', 'chatbot', 'checkout', 'cms', 'cookie', 'cpt', 'crm', 'css', 'csv', 'custom', 'dashboard', 'data', 'dev', 'digital', 'docs', 'ecommerce', 'editor', 'email', 'embed', 'export', 'faq', 'feed', 'field', 'filterable', 'form', 'frontend', 'gallery', 'gdpr', 'grid', 'hotspot', 'html', 'icon', 'image', 'import', 'inline', 'js', 'json', 'kit', 'lightbox', 'lite', 'login', 'lookbook', 'media', 'menu', 'mega', 'meta', 'mini', 'mobile', 'modal', 'multi', 'multisite', 'omni', 'uber', 'newsletter', 'online', 'page', 'pdf', 'php', 'plugin', 'popup', 'portfolio', 'post', 'pro', 'qr', 'rest', 'rss', 'schema', 'search', 'security', 'seo', 'shop', 'shortcode', 'signup', 'sitemap', 'site', 'slider', 'sms', 'social', 'store', 'svg', 'sync', 'tab', 'tech', 'toolkit', 'tool', 'ui', 'ux', 'video', 'web', 'webhook', 'website', 'widget', 'wp', 'xml' ) );
	}
	return $g;
}

/**
 * Whether a word is a dictionary or generic word, also in plural or derived
 * forms the word list does not hold (prices, updater, explorers).
 *
 * @param string $w Lower-case word.
 * @return bool
 */
function gk_is_common( $w ) {
	$d = gk_dict();
	$g = gk_generic_terms();
	if ( isset( $d[ $w ] ) || isset( $g[ $w ] ) ) {
		return true;
	}
	foreach ( array( 'ies' => 'y', 'es' => '', 's' => '', 'ers' => '', 'er' => '', 'r' => '', 'ed' => '', 'd' => '', 'ing' => '', 'able' => '' ) as $suffix => $add ) {
		if ( strlen( $w ) > strlen( $suffix ) + 2 && substr( $w, -strlen( $suffix ) ) === $suffix ) {
			$base = substr( $w, 0, -strlen( $suffix ) ) . $add;
			if ( isset( $d[ $base ] ) || isset( $g[ $base ] ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Classify one name word: brand, coined, compound (two common words joined,
 * such as "hotspot" or "jetshield") or common.
 *
 * @param string   $w      Lower-case word.
 * @param string[] $brands Normalized author and contributor names.
 * @param string[] $tm     Trademark words (never distinctive for you).
 * @return string
 */
function gk_word_kind( $w, array $brands, array $tm ) {
	if ( in_array( $w, $brands, true ) ) {
		return 'brand';
	}
	if ( in_array( $w, $tm, true ) || strlen( $w ) < 4 || gk_is_common( $w ) ) {
		return 'common';
	}
	for ( $i = 3, $n = strlen( $w ); $i <= $n - 3; $i++ ) {
		if ( gk_is_common( substr( $w, 0, $i ) ) && gk_is_common( substr( $w, $i ) ) ) {
			return 'compound';
		}
	}
	return 'coined';
}

/**
 * Judge a display name (or a slug turned into words).
 *
 * Words after "for" or "with" name the integration target and never count.
 * A distinctive word only after "by" is too late: it must be at the start.
 *
 * @param string   $text   Name, or slug with hyphens replaced by spaces.
 * @param string[] $brands Normalized author and contributor names.
 * @param string[] $tm     Trademark words.
 * @return array{0:string,1:string[]} Verdict (ok, late, weak, generic) and the words behind it.
 */
function gk_name_check( $text, array $brands, array $tm ) {
	$words = static function ( $s ) {
		return array_values( array_filter( preg_split( '/[^a-z0-9]+/', strtolower( $s ) ), 'strlen' ) );
	};
	$parts  = preg_split( '/\s+(for|with|by)\s+/i', trim( $text ), -1, PREG_SPLIT_DELIM_CAPTURE );
	$base   = $words( $parts[0] );
	$byline = array();
	for ( $i = 1; $i + 1 < count( $parts ); $i += 2 ) {
		if ( 'by' === strtolower( $parts[ $i ] ) ) {
			$byline = array_merge( $byline, $words( $parts[ $i + 1 ] ) );
		}
	}

	$strong = array();
	$weak   = array();
	foreach ( $base as $pos => $w ) {
		$k = gk_word_kind( $w, $brands, $tm );
		if ( 'brand' === $k || 'coined' === $k ) {
			$strong[ $pos ] = $w;
		} elseif ( 'compound' === $k ) {
			$weak[] = $w;
		}
	}
	// A brand written as several words: "Infinity Tech Care Prices".
	$joined = implode( '', $base );
	foreach ( $brands as $b ) {
		$p = strpos( $joined, $b );
		if ( false !== $p ) {
			$strong[ 0 === $p ? 0 : 1000 ] = $b;
		}
	}

	if ( isset( $strong[0] ) ) {
		return array( 'ok', array( $strong[0] ) );
	}
	if ( $strong ) {
		return array( 'late', array_values( $strong ) );
	}
	foreach ( $byline as $w ) {
		$k = gk_word_kind( $w, $brands, $tm );
		if ( 'brand' === $k || 'coined' === $k ) {
			return array( 'late', array( $w ) );
		}
	}
	if ( $weak ) {
		return array( 'weak', $weak );
	}
	return array( 'generic', $base );
}

if ( ! empty( $H['Plugin Name'] ) ) {
	$pname  = $H['Plugin Name'];
	$tm_all = isset( $tm ) ? $tm : array();
	$brands = array();
	foreach ( array_merge( array( isset( $H['Author'] ) ? $H['Author'] : '' ), explode( ',', isset( $R['Contributors'] ) ? $R['Contributors'] : '' ) ) as $b ) {
		$b = preg_replace( '/[^a-z0-9]/', '', strtolower( $b ) );
		if ( strlen( $b ) >= 4 ) {
			$brands[] = $b;
			// The brand without a generic tail: "ShapedPlugin" -> "shaped" (Shaped Funnel was not name-flagged).
			$stem = preg_replace( '/(?:plugins?|wp|dev|devs|studio|labs?|team|inc|themes?|soft|software|hq|io|tech|digital|media|web|apps?)$/', '', $b );
			if ( $stem !== $b && strlen( $stem ) >= 4 ) {
				$brands[] = $stem;
			}
		}
	}
	$brands  = array_values( array_unique( $brands ) );
	$no_dict = ! gk_dict();
	$rough   = $no_dict ? ' (No system word list was found, so this is a rough check.)' : '';

	list( $nv, $nw ) = gk_name_check( $pname, $brands, $tm_all );
	if ( 'generic' === $nv ) {
		gk_add( $no_dict ? 'VERIFY' : 'BLOCKER', 'A6 generic name', "'$pname' is built only from generic, descriptive words. The automated naming pre-review pended Hotspot Product Explorer for exactly this. Start the name and the slug with a distinctive identifier: your brand or a coined word (see rules.md A6)." . $rough, $slug . '.php', 0 );
	} elseif ( 'late' === $nv ) {
		gk_add( 'WARN', 'A6 identifier position', "The distinctive part of '$pname' (" . implode( ', ', $nw ) . ') is not at the start. Reviewers want it first: "Prices for WooCommerce by infinitytechcare" fails, "infinitytechcare Prices Updater for WooCommerce" passes.', $slug . '.php', 0 );
	} elseif ( 'weak' === $nv ) {
		gk_add( 'WARN', 'A6 weak name', "Only '" . implode( "', '", $nw ) . "', two common words joined, makes '$pname' stand out. Reviewers may still call it generic. Search wordpress.org and a search engine for similar names, or start with your brand." . $rough, $slug . '.php', 0 );
	}

	// The slug must carry the identifier too.
	list( $sv ) = gk_name_check( str_replace( '-', ' ', $slug ), $brands, $tm_all );
	if ( 'ok' === $nv && 'ok' !== $sv ) {
		gk_add( 'WARN', 'A6 slug', "The name has a distinctive identifier but the slug '$slug' does not start with it. Use a slug that does, and state it when you submit.", '', 0 );
	}

	// Trademark blends: "PricesPress", "WooPrices".
	foreach ( preg_split( '/[^a-z0-9]+/', strtolower( $pname . ' ' . str_replace( '-', ' ', $slug ) ) ) as $w ) {
		if ( strlen( $w ) < 6 || in_array( $w, $tm_all, true ) || gk_is_common( $w ) ) {
			continue;
		}
		if ( preg_match( '/press$|^woo|wordpress|woocommerce|gutenberg|elementor/', $w ) ) {
			gk_add( 'WARN', 'A6 portmanteau', "'$w' blends a trademark or project name into a word. Reviewers reject portmanteaus such as \"PricesPress\".", '', 0 );
			break;
		}
	}

	// WordPress.org builds the slug from the display name.
	$auto = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $pname ) ), '-' );
	if ( '' !== $auto && $auto !== $slug ) {
		gk_add( 'VERIFY', 'B1 slug from name', "WordPress.org derives the slug from the display name, which gives '$auto', not the folder slug '$slug'. To get '$slug', state it in the Additional Information field when you submit, then check the confirmation email.", '', 0 );
	}

	// The display name must be the same in the readme and the header.
	if ( null !== $readme && preg_match( '/^\s*===\s*(.+?)\s*===/m', $readme, $rt ) && 0 !== stripos( trim( $rt[1] ), trim( $pname ) ) ) {
		gk_add( 'WARN', 'F name mismatch', "The readme title '{$rt[1]}' does not start with the header Plugin Name '$pname'. A tagline after the name is fine (\"ShieldXen – Malware Scanner\" was approved), but change both when you rename.", 'readme.txt', 0 );
	}
}

/* ------------------------------------------------------------------ */
/* Guideline patterns: GPL (G1/G2/G4) and locked functionality (G5/G9) */
/* The automated pre-review flags these with "Have you read the        */
/* guidelines and this plugin complies with them?" (A5, Filtrova).     */
/* ------------------------------------------------------------------ */

/** Best-effort license id from a file header or license text. '' = none found. */
function gk_license_id( $txt ) {
	$ids = array(
		'AGPL'              => '/\bAGPL|GNU Affero/i',
		'LGPL'              => '/\bLGPL|Lesser General Public/i',
		'GPL-3.0'           => '/\bGPL[- ]?v?3|GNU General Public License,? (?:version|v) ?3/i',
		'GPL-2.0+'          => '/\bGPL[- ]?v?2(?:\.0)?(?:\+|-or-later| or later)|version 2 of the License, or\s+\(at your option\) any later/i',
		'GPL-2.0'           => '/\bGPL[- ]?v?2|GNU General Public License,? (?:version|v) ?2/i',
		'GPL'               => '/\bGPL\b|GNU General Public License/i',
		'MIT'               => '/\bMIT\b|Permission is hereby granted, free of charge/i',
		'BSD'               => '/\bBSD\b|Redistribution and use in source and binary forms/i',
		'Apache-2.0'        => '/Apache License|Apache-2\.0/i',
		'MPL-2.0'           => '/Mozilla Public License|\bMPL-2\.0/i',
		'ISC'               => '/\bISC\b/',
		'OFL'               => '/SIL Open Font License|\bOFL\b/i',
		'CC0/Public domain' => '/\bCC0\b|public domain|\bUnlicense\b|\bWTFPL\b/i',
	);
	foreach ( $ids as $id => $re ) {
		if ( preg_match( $re, $txt ) ) {
			return $id;
		}
	}
	return '';
}

$plugin_lic  = isset( $H['License'] ) ? gk_lic( $H['License'] ) : '';
$gpl2_only   = (bool) preg_match( '/gpl2(?!\+)/', $plugin_lic );
$LICINV      = array(); // label => license.
$text_ext    = array( 'php', 'js', 'mjs', 'cjs', 'jsx', 'ts', 'tsx', 'css', 'scss', 'txt', 'md', 'json', 'html', 'htm', 'xml' );
$third_party = '#(^|/)(vendor|vendor_prefixed|vendor-prefixed|lib|libs|library|libraries|third[-_]party|external|bower_components)/#i';

/* Composer packages: the license is in vendor/composer/installed.json. */
if ( isset( $files['vendor/composer/installed.json'] ) ) {
	$ij   = json_decode( (string) file_get_contents( $files['vendor/composer/installed.json'] ), true );
	$pkgs = isset( $ij['packages'] ) ? $ij['packages'] : ( is_array( $ij ) ? $ij : array() );
	foreach ( $pkgs as $p ) {
		if ( empty( $p['name'] ) ) {
			continue;
		}
		$pl                               = empty( $p['license'] ) ? '' : implode( ' OR ', (array) $p['license'] );
		$LICINV[ 'composer: ' . $p['name'] ] = '' === $pl ? '(none declared)' : $pl;
		if ( '' === $pl || preg_match( '/proprietary/i', $pl ) ) {
			gk_add( 'BLOCKER', 'G1 non-GPL license', "Composer package {$p['name']} declares license '" . ( '' === $pl ? 'none' : $pl ) . "'. Every bundled package must be GPL-compatible.", 'vendor/composer/installed.json', 0 );
		} elseif ( $gpl2_only && preg_match( '/GPL-3|Apache-2|AGPL|LGPL-3/i', $pl ) && ! preg_match( '/MIT|BSD|GPL-2\.0-or-later|GPL-2\.0\+/i', $pl ) ) {
			gk_add( 'WARN', 'G1 GPLv2-only conflict', "Composer package {$p['name']} is $pl, which is not compatible with the plugin's GPLv2-only license. Change the plugin license to 'GPLv2 or later' (header and readme).", 'vendor/composer/installed.json', 0 );
		}
	}
}

$NONGPL = array(
	array( 'BLOCKER', '/\bCC[- ]BY[- ](?:NC|ND)\b|Creative Commons[^\n]{0,40}(?:Non-?Commercial|No-?Deriv)|\bNon-?Commercial (?:use|purposes|license)/i', 'Non-commercial / no-derivatives (Creative Commons NC/ND) license. Not GPL-compatible: users must be free to sell and modify.' ),
	array( 'BLOCKER', '/\bEnvato\b|\bCodeCanyon\b|\bThemeForest\b|\b(?:Regular|Extended) License\b/i', 'Envato / CodeCanyon item. Marketplace licenses are not GPL-compatible for bundled code.' ),
	array( 'BLOCKER', '/proprietary (?:and confidential|license|software of|code of)|this (?:software|file|code|library) is proprietary|\bLicense:\s*proprietary/i', 'Proprietary license.' ),
	array( 'BLOCKER', '/Business Source License|\bBUSL-1|Server Side Public License|\bSSPL\b|Elastic License|Commons Clause/i', 'Source-available license (BUSL / SSPL / Elastic / Commons Clause). Not GPL-compatible.' ),
	array( 'BLOCKER', '/shall be used for Good,? not Evil/i', 'JSON License ("Good, not Evil"). Not GPL-compatible. Replace the library (e.g. with core JSON functions).' ),
	array( 'BLOCKER', '/may not (?:be )?(?:re)?distribut|do not (?:re)?distribute|not (?:be )?(?:re)?distributed without|redistribution (?:is )?(?:strictly )?prohibited|unauthori[sz]ed (?:copying|use|distribution|redistribution)|licensed (?:for use )?only (?:to|on|for) (?:one|a single|the purchaser)/i', 'Redistribution / modification is restricted. GPL freedoms 2 and 3 (redistribute, modify) must apply to every file.' ),
	array( 'BLOCKER', '/Font ?Awesome Pro|fontawesome-pro|@fortawesome\/pro-|\bfa-(?:thin|duotone|sharp)\b/i', 'Font Awesome Pro is a commercial license. Use Font Awesome Free or Dashicons.' ),
	array( 'VERIFY', '/GreenSock|\bGSAP\b|Highcharts|amCharts|Slider Revolution|LayerSlider|Isotope PACKAGED|Metafizzy commercial|\bFlickity\b|fancyapps|Fancybox v?[45]\b/i', 'Library with a dual or non-GPL license (GSAP standard license, Highcharts, amCharts, Revolution/LayerSlider, Metafizzy commercial, Fancybox 4+). Confirm the exact license allows GPL redistribution, or replace it.' ),
);

foreach ( $files as $rel => $abs ) {
	$first = explode( '/', $rel )[0];
	if ( false !== strpos( $rel, '/' ) && in_array( $first, array( 'tests', 'test', '.github', '.wordpress-org', '.claude', 'node_modules', '.git' ), true ) ) {
		continue;
	}
	$e       = gk_ext( $rel );
	$base    = basename( $rel );
	if ( false === strpos( $rel, '/' ) && 'md' === $e && ! preg_match( '/^(readme|changelog|license)\.md$/i', $base ) ) {
		continue; // Internal docs (CLAUDE.md, AGENTS.md…) do not ship; PACKAGING flags them.
	}
	$is_lic  = (bool) preg_match( '/^(licen[cs]e|copying|notice)(\.|$)/i', $base );
	if ( ! $is_lic && ! in_array( $e, $text_ext, true ) ) {
		continue;
	}
	if ( filesize( $abs ) > 4 * 1024 * 1024 ) {
		continue;
	}
	$src  = (string) file_get_contents( $abs );
	$head = substr( $src, 0, 4000 );
	$tp   = gk_is_vendor( $rel ) || preg_match( $third_party, $rel ) || preg_match( '/\.min\.(js|css)$/', $rel );
	$lid  = gk_license_id( $head );

	/* G1: non-GPL license markers. Skip the plugin's own GPL/MIT license text files. */
	$tp_dir = gk_is_vendor( $rel ) || preg_match( $third_party, $rel );
	foreach ( $is_lic && '' !== gk_license_id( $head ) ? array() : $NONGPL as $r ) {
		if ( 'VERIFY' === $r[0] && ! $tp && ! $is_lic && ! preg_match( '/^\s*\/\*!|@license\b/', substr( $src, 0, 600 ) ) ) {
			continue; // Dual-license libraries: check the library file itself, not every file that mentions it.
		}
		if ( preg_match( $r[1], $src, $m, PREG_OFFSET_CAPTURE ) ) {
			$ln = gk_line_at( $src, $m[0][1] );
			gk_add( $r[0], 'G1 non-GPL license', $r[2], $rel, $ln, substr( trim( strtok( substr( $src, $m[0][1] ), "\n" ) ), 0, 160 ) );
		}
	}
	if ( preg_match( '/All rights reserved/i', $head, $m, PREG_OFFSET_CAPTURE ) && '' === gk_license_id( $head ) ) {
		$ln = gk_line_at( $head, $m[0][1] );
		gk_add( 'WARN', 'G1 all rights reserved', '"All rights reserved" with no open-source license in the header. Add the GPL-compatible license (or replace the file).', $rel, $ln, gk_line_text( $rel, $ln ) );
	}

	/* G1: GPLv2-only plugin bundling GPLv3 / Apache-2.0 code. */
	$banner = (bool) preg_match( '/^\s*\/\*!|@license\b/', substr( $src, 0, 600 ) );
	if ( ( $tp_dir || ( preg_match( '/\.min\.(js|css)$/', $rel ) && ( $banner || '' !== $lid ) ) ) && in_array( $e, array( 'js', 'css', 'php' ), true ) && ! preg_match( '#^vendor/#', $rel ) ) {
		$LICINV[ $rel ] = '' === $lid ? '(no license header)' : $lid;
		if ( '' === $lid ) {
			gk_add( 'VERIFY', 'G1 unknown license', 'Third-party file with no license header. Confirm its license is GPL-compatible, keep the header, and credit it in the readme.', $rel, 1 );
		}
	}
	if ( $gpl2_only && $tp && in_array( $lid, array( 'GPL-3.0', 'Apache-2.0', 'AGPL' ), true ) ) {
		gk_add( 'WARN', 'G1 GPLv2-only conflict', "Bundled $lid code is not compatible with the plugin's GPLv2-only license. Change the plugin license to 'GPLv2 or later' (header and readme).", $rel, 1 );
	}

	/* G4: obfuscation / packed / encoded code (any file, vendor included). */
	if ( in_array( $e, array( 'js', 'mjs', 'cjs', 'php' ), true ) ) {
		$g4 = array(
			'/eval\s*\(\s*function\s*\(\s*p\s*,\s*a\s*,\s*c\s*,\s*k\s*,\s*e\s*,\s*[rd]\s*\)/' => 'Dean Edwards packer output.',
			'/\bsg_load\s*\(|<\?php\s+@Zend;|<\?php\s+\/\/[0-9a-f]{4,5}\b|requires the ionCube (?:PHP )?Loader|\bsg_get_const\s*\(/i' => 'Encoded PHP (ionCube / SourceGuardian / Zend Guard).',
		);
		foreach ( $g4 as $re => $what ) {
			if ( preg_match( $re, $src, $m, PREG_OFFSET_CAPTURE ) ) {
				gk_add( 'BLOCKER', 'G4 obfuscated code', "$what Code must be human-readable (GPL freedom 1: study the source).", $rel, gk_line_at( $src, $m[0][1] ) );
			}
		}
		if ( preg_match_all( '/\b_0x[0-9a-f]{4,6}\b/i', $src ) >= 10 ) {
			gk_add( 'BLOCKER', 'G4 obfuscated code', 'javascript-obfuscator style names (_0x1a2b…). Code must be human-readable.', $rel, 1 );
		}
		if ( 'php' === $e && preg_match( '/[\'"][A-Za-z0-9+\/=]{1500,}[\'"]/', $src, $m, PREG_OFFSET_CAPTURE ) ) {
			gk_add( 'VERIFY', 'G4 encoded blob', 'Very long base64-like string in PHP. Reviewers treat encoded payloads as obfuscation unless it is clearly data (an image or font).', $rel, gk_line_at( $src, $m[0][1] ) );
		}
		if ( 'php' !== $e && ! gk_is_vendor( $rel ) && ! preg_match( '/\.min\.(js|css)$/', $rel ) && ! preg_match( '#(^|/)(build|dist)/#', $rel ) ) {
			$longest = max( array_map( 'strlen', explode( "\n", $src ) ) );
			if ( $longest > 3000 ) {
				gk_add( 'VERIFY', 'G4 minified source', "Line of $longest characters in a file not named .min. If this is minified/compiled, ship the readable source (or link the public repo) and document the build in the readme.", $rel, 1 );
			}
		}
	}
}

/* G5 / G9: locked or restricted functionality. Own code only (not vendor). */
$LOCK_RULES = array(
	array( 'BLOCKER', 'G5 premium code shipped', '/\b\w*__premium_only\b|[\'"]is_premium[\'"]\s*=>\s*true|[\'"]is_premium_only[\'"]\s*=>\s*true/', 'Freemius premium-only code or is_premium => true is in the free build. Premium code must not be in the WordPress.org copy (Freemius strips __premium_only blocks only when you deploy the free version).' ),
	array( 'WARN', 'G5 locked feature marker', '/\b(?:pro[_-]?only|only[_-]?pro|pro[_-]feature|pro[_-]locked|locked[_-](?:pro|feature)|premium[_-](?:only|feature|locked)|is[_-]pro[_-](?:feature|option|field|module|block)|requires?[_-]pro)\b|\(\s*(?:pro|premium)\s*\)|\[\s*(?:pro|premium)\s*\]|>\s*(?:pro|premium)\s*<\//i', 'Pro-only / locked feature marker. The free plugin must not show features that exist in the UI but are disabled until you pay (G5 trialware, G9 implying users must pay for included features). Remove the locked controls; keep upsells to a separate, dismissible notice or menu (G11).' ),
	array( 'VERIFY', 'G5 upsell text', '/upgrade to (?:the )?(?:pro|premium)|(?:available|only|included) in (?:the )?(?:pro|premium)|\b(?:get|go|buy) (?:the )?pro\b|\bpro (?:version|features?|only)\b|premium (?:version|features?)|unlock (?:this|all|more|the|pro|premium|powerful)/i', 'Upsell wording. Upsells are allowed (G11), but not next to a locked or disabled control, not as a teaser for a feature in this plugin, and not as a nag on every admin screen.' ),
	array( 'WARN', 'G5 trial or quota', '/\btrial (?:period|expired|ends?|days?|version)\b|\bdays? (?:left|remaining)\b|\bfree (?:version|plan)\b[^\n]{0,40}\b(?:limited|limits?|only allows?|allows only|up to \d+)|\blimit (?:reached|exceeded)|\bupgrade to (?:add|create|use|unlock) more\b/i', 'Trial, expiry or usage quota. G5 forbids features that stop working after a trial or quota, and limits that push users to pay.' ),
	array( 'WARN', 'G5/G6 license check', '/(?:activate|deactivate|check|validate|verify)_licen[cs]e|licen[cs]e_(?:status|key|valid|active|expir\w*)|is_licen[cs]e_(?:valid|active)|edd_action|am-software-api|woo_sl_action|\bpurchase[_-]code\b/i', 'License-key handling in the free plugin. A service that only validates a license is not a valid SaaS (G6), and features gated by a key are trialware (G5). Move it to the Pro add-on.' ),
);
$has_js_src = false;
foreach ( $js_files as $rel => $abs ) {
	if ( preg_match( '/\.(jsx|tsx?)$/', $rel ) ) {
		$has_js_src = true;
		break;
	}
}
foreach ( $php_files + $js_files + $css_files as $rel => $abs ) {
	if ( preg_match( '/\.min\.(js|css)$/', $rel ) && isset( $files[ preg_replace( '/\.min\.(js|css)$/', '.$1', $rel ) ] ) ) {
		continue;
	}
	$first = explode( '/', $rel )[0];
	if ( in_array( $first, array( 'tests', 'test', 'languages', 'lang', 'i18n' ), true ) || preg_match( '/\.l10n\.php$/', $rel ) ) {
		continue; // Translations repeat the source strings.
	}
	$hay = isset( $TOK[ $rel ] ) ? gk_code_only( $TOK[ $rel ] ) : (string) file_get_contents( $abs );
	if ( $has_js_src && ! isset( $TOK[ $rel ] ) && max( array_map( 'strlen', explode( "\n", $hay ) ) ) > 3000 ) {
		continue; // Built bundle: its .jsx/.ts source is scanned instead.
	}
	foreach ( $LOCK_RULES as $r ) {
		if ( ! preg_match_all( $r[2], $hay, $mm, PREG_OFFSET_CAPTURE ) ) {
			continue;
		}
		$done = array();
		foreach ( $mm[0] as $hit ) {
			$line = gk_line_at( $hay, $hit[1] );
			if ( isset( $done[ $line ] ) ) {
				continue;
			}
			$done[ $line ] = true;
			$sev  = $r[0];
			$msg  = $r[3];
			$ctx  = substr( $hay, max( 0, $hit[1] - 300 ), 600 );
			if ( 'G5 trial or quota' === $r[1] && ! preg_match( '/upgrade|\bpro\b|premium|purchase|\bbuy\b|\bpay|licen[cs]e/i', $ctx ) ) {
				continue; // A rate or API limit, not a paywall.
			}
			if ( 'BLOCKER' !== $sev && preg_match( '/\bdisabled\b|readonly|aria-disabled|pointer-events\s*:\s*none|cursor\s*:\s*not-allowed/i', $ctx ) ) {
				$sev = 'BLOCKER';
				$msg = 'Disabled control next to a Pro / locked marker: a feature shown in the free plugin that only works after paying. This is what the pre-review tool flags as "restrict or lock functionality" (G1, G5, G9). Remove the control from the free plugin.';
			}
			gk_add( $sev, $r[1], $msg, $rel, $line, gk_line_text( $rel, $line ) );
		}
	}
}
if ( null !== $readme ) {
	if ( preg_match( '/\bfree version\b[^\n]{0,60}\b(?:limited|only allows?|up to \d+)|\brequires? (?:a |the )?(?:license|licence|pro|premium)(?: key| version)? to (?:use|work|unlock)|\(\s*pro\s*\)|\[\s*pro\s*\]|\bpro only\b/i', $readme, $m, PREG_OFFSET_CAPTURE ) ) {
		gk_add( 'WARN', 'G9 readme paid features', 'The readme marks features as Pro-only or says the free version is limited. List only what this plugin does; describe the Pro add-on separately, without implying included features need payment.', 'readme.txt', gk_line_at( $readme, $m[0][1] ), substr( trim( strtok( substr( $readme, $m[0][1] ), "\n" ) ), 0, 160 ) );
	}
	if ( $LICINV && ! preg_match( '/^==\s*(?:Credits|Third[- ]party|Libraries|Copyright|Licen[cs]es?)\b/mi', $readme ) && ! preg_match( '/\b(?:MIT|BSD|Apache|ISC|OFL|MPL)\b/', $readme ) ) {
		gk_add( 'WARN', 'G1 credits', 'Third-party files ship, but readme.txt names no library or its license. Add a credits section: library, version, license, link.', 'readme.txt', 0 );
	}
}

/* ------------------------------------------------------------------ */
/* Packaging (E)                                                       */
/* ------------------------------------------------------------------ */

$dev_names = array( '.git', '.github', '.gitignore', '.gitattributes', '.gitlab-ci.yml', '.editorconfig', '.DS_Store', 'node_modules', 'tests', 'test', 'phpunit.xml', 'phpunit.xml.dist', 'phpcs.xml', 'phpcs.xml.dist', '.phpcs.xml', '.phpcs.xml.dist', 'phpstan.neon', 'phpstan.neon.dist', '.wordpress-org', '.distignore', '.pcpignore', 'CLAUDE.md', 'AGENTS.md', '.claude', '.vscode', '.idea', 'Gruntfile.js', 'gulpfile.js', '.eslintrc', '.eslintrc.js', '.eslintrc.json', '.prettierrc', '.stylelintrc', '.stylelintrc.json', 'bower.json', '.travis.yml', 'docker-compose.yml', 'Dockerfile', '.env' );
$allowed   = array( 'php', 'js', 'mjs', 'cjs', 'jsx', 'ts', 'tsx', 'css', 'scss', 'sass', 'less', 'txt', 'md', 'png', 'svg', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico', 'json', 'xml', 'pot', 'po', 'mo', 'woff', 'woff2', 'ttf', 'eot', 'otf', 'map', 'lock', 'html', 'htm' );
foreach ( array_keys( $dirs + $files ) as $rel ) {
	$base = basename( $rel );
	if ( false !== strpos( $rel, '/' ) && in_array( $base, array( '.DS_Store' ), true ) ) {
		gk_add( 'PACKAGING', 'E dev file', 'Exclude from the release zip.', $rel );
		continue;
	}
	if ( false === strpos( $rel, '/' ) && in_array( $base, $dev_names, true ) ) {
		gk_add( 'PACKAGING', 'E dev file', 'Development file or folder: exclude it from the release zip.', $rel );
	}
}
foreach ( $files as $rel => $abs ) {
	if ( preg_match( '#(^|/)(\.git|node_modules)/#', $rel ) ) {
		continue;
	}
	$e = gk_ext( $rel );
	if ( in_array( explode( '/', $rel )[0], $dev_names, true ) && false !== strpos( $rel, '/' ) ) {
		continue;
	}
	if ( false === strpos( $rel, '/' ) && 'md' === $e && ! in_array( strtolower( basename( $rel ) ), array( 'readme.md', 'changelog.md', 'license.md' ), true ) ) {
		gk_add( 'PACKAGING', 'E internal doc', 'Internal document: exclude it from the release zip.', $rel );
	} elseif ( '' !== $e && ! in_array( $e, $allowed, true ) && '.DS_Store' !== basename( $rel ) && ! in_array( basename( $rel ), $dev_names, true ) ) {
		gk_add( 'PACKAGING', 'E unusual file type', "'.$e' is not a typical plugin file. Remove it or justify it.", $rel );
	}
}
$core_libs = array( '/^jquery(-\d[\d.]*)?(\.min)?\.js$/i', '/^jquery-ui(\.min)?\.js$/i', '/^(react|react-dom)(\.production|\.development)?(\.min)?\.js$/i', '/^lodash(\.min)?\.js$/i', '/^moment(\.min)?\.js$/i', '/^underscore([.-]min)?\.js$/i', '/^backbone([.-]min)?\.js$/i', '/^imagesloaded(\.pkgd)?(\.min)?\.js$/i', '/^masonry(\.pkgd)?(\.min)?\.js$/i', '/^clipboard(\.min)?\.js$/i', '/^jquery\.form(\.min)?\.js$/i', '/^(PasswordHash|class-phpass|class-phpmailer|class-simplepie)\.php$/i' );
foreach ( $files as $rel => $abs ) {
	foreach ( $core_libs as $re ) {
		if ( preg_match( $re, basename( $rel ) ) ) {
			gk_add( 'BLOCKER', 'D bundled core library', 'WordPress already ships this library. Enqueue the core copy instead of bundling it.', $rel );
		}
	}
}
foreach ( array_keys( $dirs ) as $rel ) {
	if ( preg_match( '#(^|/)(PHPMailer|SimplePie|phpmailer|simplepie)$#', $rel ) ) {
		gk_add( 'BLOCKER', 'D bundled core library', 'WordPress already ships this library.', $rel );
	}
	if ( preg_match( '#^vendor/(phpunit|squizlabs|wp-coding-standards|phpstan|dealerdirect|mockery|brain|phpcompatibility|yoast/phpunit-polyfills|10up/wp_mock)$#', $rel ) ) {
		gk_add( 'BLOCKER', 'E dev dependencies', 'Dev dependency in vendor/. Build with composer install --no-dev.', $rel );
	}
}
if ( isset( $dirs['vendor'] ) && ! isset( $files['composer.json'] ) ) {
	gk_add( 'BLOCKER', 'G4 composer.json', 'vendor/ is shipped without composer.json.', 'vendor' );
}
$has_build = false;
foreach ( $files as $rel => $abs ) {
	if ( gk_is_vendor( $rel ) ) {
		continue;
	}
	if ( preg_match( '/\.min\.(js|css)$/', $rel ) ) {
		$plain = preg_replace( '/\.min\.(js|css)$/', '.$1', $rel );
		if ( ! isset( $files[ $plain ] ) ) {
			$has_build = true;
		}
	}
	if ( preg_match( '#(^|/)build/.+\.asset\.php$#', $rel ) ) {
		$has_build = true;
	}
}
if ( $has_build && null !== $readme && ! preg_match( '/github\.com|gitlab\.com|bitbucket\.org|source code|npm (?:run|install)|build (?:tools?|steps?|process)/i', $readme ) && ! isset( $files['package.json'] ) ) {
	gk_add( 'BLOCKER', 'G4 source for built assets', 'Minified or built assets ship without their source or a documented public repo and build steps in the readme.', 'readme.txt' );
}

/* ------------------------------------------------------------------ */
/* Report                                                              */
/* ------------------------------------------------------------------ */

$max = max( 1, (int) $opt['max'] );
echo "# wporg-gatekeeper scan: $slug\n\n";
printf( "Scanned %d PHP, %d JS, %d CSS files (vendor/ and node_modules/ are excluded from code rules).\n\n", count( $php_files ), count( $js_files ), count( $css_files ) );
printf( "**BLOCKER: %d · WARN: %d · VERIFY: %d · PACKAGING: %d**\n\n", count( $F['BLOCKER'] ), count( $F['WARN'] ), count( $F['VERIFY'] ), count( $F['PACKAGING'] ) );

echo "## Prefix inventory (A1)\n\n";
if ( '' !== $dominant ) {
	printf( "This plugin is using the prefix \"%s\" for %d element(s).", $dominant, $counts[ $dominant ] );
	$others = array_slice( $counts, 1, 4, true );
	if ( $others ) {
		echo ' Other leading segments: ' . implode( ', ', array_map(
			function ( $k, $v ) {
				return "\"$k\" ($v)";
			},
			array_keys( $others ),
			$others
		) ) . '.';
	}
	echo "\n\n";
}
echo 'Accepted prefixes: ' . ( $accepted ? '`' . implode( '`, `', $accepted ) . '`' : '(none)' ) . "\n\n";
echo 'Namespace roots: ' . ( $NS ? '`' . implode( '`, `', array_keys( $NS ) ) . '`' : '(none)' ) . "\n\n";
printf( "Names checked: %d · outliers: %d · dynamic/unresolved: %d\n\n", count( $INV ), count( $outliers ), count( $dynamic ) );
if ( $dynamic ) {
	echo "<details><summary>Dynamic names to verify by hand</summary>\n\n";
	foreach ( array_slice( $dynamic, 0, $max ) as $e ) {
		echo "- {$e['file']}:{$e['line']}  {$e['kind']}  `{$e['src']}`\n";
	}
	if ( count( $dynamic ) > $max ) {
		echo '- ... and ' . ( count( $dynamic ) - $max ) . " more\n";
	}
	echo "\n</details>\n\n";
}

echo "## License inventory (G1/G2)\n\n";
echo 'Plugin license: ' . ( empty( $H['License'] ) ? '(missing)' : $H['License'] ) . ( $gpl2_only ? ' (GPLv2 only: GPLv3 / Apache-2.0 code is not compatible)' : '' ) . "\n\n";
if ( $LICINV ) {
	ksort( $LICINV );
	foreach ( array_slice( $LICINV, 0, $max * 2, true ) as $what => $lic ) {
		echo "- `$what`: $lic\n";
	}
	if ( count( $LICINV ) > $max * 2 ) {
		echo '- ... and ' . ( count( $LICINV ) - $max * 2 ) . " more\n";
	}
	echo "\nUse this list for the readme credits and for the reply to a pre-review email.\n\n";
} else {
	echo "No third-party libraries detected (vendor/, lib/, libs/, third-party/ folders).\n\n";
}

foreach ( array( 'BLOCKER', 'WARN', 'VERIFY', 'PACKAGING' ) as $sev ) {
	if ( ! $F[ $sev ] ) {
		continue;
	}
	echo "## $sev\n\n";
	$by = array();
	foreach ( $F[ $sev ] as $f ) {
		$by[ $f['rule'] ][] = $f;
	}
	ksort( $by );
	foreach ( $by as $rule => $list ) {
		echo "### $rule (" . count( $list ) . ")\n\n";
		$seen_msg = array();
		foreach ( array_slice( $list, 0, $max ) as $f ) {
			$loc = '' === $f['file'] ? '' : ( $f['line'] ? "{$f['file']}:{$f['line']}" : $f['file'] );
			$msg = isset( $seen_msg[ $f['msg'] ] ) ? '' : $f['msg'];
			$seen_msg[ $f['msg'] ] = true;
			echo '- ' . ( '' !== $loc ? "`$loc`" : '' ) . ( '' !== $msg ? ( '' !== $loc ? '  ' : '' ) . $msg : '' ) . "\n";
			if ( '' !== $f['snip'] ) {
				echo '  `' . str_replace( '`', "'", $f['snip'] ) . "`\n";
			}
		}
		if ( count( $list ) > $max ) {
			echo '- ... and ' . ( count( $list ) - $max ) . " more\n";
		}
		echo "\n";
	}
}

echo "---\nThis is a static scan. Also run Plugin Check (`wp plugin check $slug`), PHPCS with WPCS, and a clean-install WP_DEBUG test.\n";
exit( $F['BLOCKER'] ? 1 : 0 );
