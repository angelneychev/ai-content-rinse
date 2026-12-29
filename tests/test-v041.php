<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/bootstrap.php';
$checks = 0;
function check041($ok, $label) {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++;
}
function request041($route, $params = []) {
    $r = new WP_REST_Request('POST', '/ai-content-rinse/v1/' . $route);
    $r->set_body_params($params);
    return rest_do_request($r);
}
wp_set_current_user(get_user_by('login', 'administrator')->ID);
$rules = ['invisible'=>true, 'dashes'=>true];
$tags = fn($code) => "\u{1F3F4}" . implode('', array_map(fn($c) => mb_chr(0xE0000 + ord($c)), str_split($code))) . "\u{E007F}";
foreach (['gbeng','gbsct','gbwls'] as $code) {
    $flag = $tags($code);
    $r = aicr_clean_text("a\u{200B}$flag\u{200B}b", true);
    check041($r['text'] === "a{$flag}b" && array_sum($r['counts']) === 2, 'Flag preserved: ' . $code);
    check041(implode('', array_column($r['segments'], 'before')) === "a\u{200B}$flag\u{200B}b", 'Flag segments reconstruct the source');
}
check041(aicr_clean_text($tags('hidden'), true)['text'] === "\u{1F3F4}", 'Other hidden tag text after a black flag is removed');
check041(aicr_clean_text("\u{E0067}\u{E0062}\u{E0065}\u{E006E}\u{E0067}\u{E007F}", true)['text'] === '', 'Tag text without a black flag is removed');
check041(aicr_clean_text($tags('gbeng'), true, ['invisible'=>false,'dashes'=>true])['text'] === $tags('gbeng'), 'Flag preserved with only dashes enabled');

$complex = "<p>a\u{200B}b</p><img data-x=" . str_repeat('a', 300000) . '>';
$id = 0;
try {
    $id = wp_insert_post(wp_slash(['post_title'=>'Rinse 0.4.1', 'post_content'=>"C:\\path a\u{200B}b", 'post_status'=>'draft']), true);
    if (is_wp_error($id)) throw new RuntimeException($id->get_error_message());
    check041(request041('paste', ['text'=>$complex, 'format'=>'html'])->get_status() === 422, 'Paste reports markup that cannot be checked');
    check041(request041('paste', ['text'=>$complex, 'format'=>'plain'])->get_data()['text'] === str_replace("\u{200B}", '', $complex), 'Plain text is still cleaned');
    check041(request041('editor-preview', ['id'=>$id, 'fields'=>['post_title'=>'', 'post_content'=>$complex, 'post_excerpt'=>'']])->get_status() === 422, 'Editor preview reports it');

    $first = aicr_fields(get_post($id));
    $p = request041('preview', ['id'=>$id, 'rules'=>$rules])->get_data();
    check041(!$p['outdated_backup'], 'No outdated record at first');
    check041(request041('apply', ['token'=>$p['token']])->get_status() === 200, 'First cleanup');
    // A matching record still protects the original text.
    $p = request041('preview', ['id'=>$id, 'rules'=>$rules])->get_data();
    check041(!$p['outdated_backup'], 'Matching record is not outdated');
    check041(request041('apply', ['token'=>$p['token']])->get_status() === 409, 'Matching record is not replaced');
    check041(get_post_meta($id, '_aicr_backup', true)['before'] === $first, 'First record kept');
    // Later edits make the record impossible to restore, so another cleanup replaces it.
    wp_update_post(wp_slash(['ID'=>$id, 'post_content'=>"C:\\later\u{200B} edit"]));
    $second = aicr_fields(get_post($id));
    check041(request041('restore', ['id'=>$id])->get_status() === 409, 'Outdated record cannot be restored');
    $p = request041('preview', ['id'=>$id, 'rules'=>$rules])->get_data();
    check041($p['outdated_backup'], 'Preview announces the replaced record');
    check041(request041('apply', ['token'=>$p['token']])->get_status() === 200, 'Second cleanup after later edits');
    check041(get_post($id)->post_content === 'C:\\later edit', 'Second cleanup saved exactly');
    check041(count(get_post_meta($id, '_aicr_backup')) === 1, 'Only one recovery record');
    check041(request041('restore', ['id'=>$id])->get_status() === 200 && aicr_fields(get_post($id)) === $second, 'Second record restores exactly');
    // A failed save must leave the earlier record in place.
    $p = request041('preview', ['id'=>$id, 'rules'=>$rules])->get_data(); request041('apply', ['token'=>$p['token']]);
    wp_update_post(['ID'=>$id, 'post_content'=>"third\u{200B}"]);
    $record = get_post_meta($id, '_aicr_backup', true);
    $p = request041('preview', ['id'=>$id, 'rules'=>$rules])->get_data();
    add_filter('wp_insert_post_empty_content', '__return_true');
    $failed = request041('apply', ['token'=>$p['token']]);
    remove_filter('wp_insert_post_empty_content', '__return_true');
    check041($failed->is_error() && get_post_meta($id, '_aicr_backup', true) === $record, 'Failed save keeps the earlier record');
    // Users who cannot save unfiltered HTML must not lose markup in either direction.
    $html = "<p>a\u{200B}b</p><iframe src=\"https://example.test/\"></iframe>";
    delete_post_meta($id, '_aicr_backup');
    wp_update_post(wp_slash(['ID'=>$id, 'post_content'=>$html]));
    $limit = function ($caps, $cap) { return 'unfiltered_html' === $cap ? ['do_not_allow'] : $caps; };
    $limited = function ($on) use ($limit) { $on ? add_filter('map_meta_cap', $limit, 10, 2) : remove_filter('map_meta_cap', $limit, 10); kses_init(); };
    $p = request041('preview', ['id'=>$id, 'rules'=>$rules])->get_data();
    $limited(true);
    $blocked = request041('apply', ['token'=>$p['token']]);
    check041($blocked->get_status() === 403 && get_post($id)->post_content === $html && !get_post_meta($id, '_aicr_backup', true), 'Cleanup that would strip HTML is refused');
    $limited(false);
    check041(request041('apply', ['token'=>$p['token']])->get_status() === 200, 'Same cleanup works with unfiltered HTML');
    $limited(true);
    check041(request041('restore', ['id'=>$id])->get_status() === 403 && (bool) get_post_meta($id, '_aicr_backup', true), 'Restore that would strip HTML keeps the record');
    $limited(false);
    check041(request041('restore', ['id'=>$id])->get_status() === 200 && get_post($id)->post_content === $html, 'Full restore');
    wp_update_post(wp_slash(['ID'=>$id, 'post_title'=>"T\u{200B}", 'post_content'=>"<p>plain\u{200B} <strong>x</strong></p>"]));
    $limited(true);
    $p = request041('preview', ['id'=>$id, 'rules'=>$rules])->get_data();
    check041(request041('apply', ['token'=>$p['token']])->get_status() === 200 && get_post($id)->post_content === '<p>plain <strong>x</strong></p>', 'Allowed HTML is cleaned for limited users');
    check041(request041('restore', ['id'=>$id])->get_status() === 200, 'Allowed HTML is restored for limited users');
    $limited(false);
} finally {
    if ($id && !is_wp_error($id)) wp_delete_post($id, true);
}
echo "Passed $checks v0.4.1 assertions.\n";
