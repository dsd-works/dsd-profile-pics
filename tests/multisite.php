<?php
// wp eval-file: a user has separate avatars per site and removing them from one site keeps the other.
use DSDWorks\AvatarManager\{Store,Portraits,Monogram};
$ok=function($n,$v){echo ($v?'PASS ':'FAIL ').$n."\n";};
$u=get_user_by('login','sub')->ID; $two=get_sites(['path'=>'/two/','fields'=>'ids'])[0];
Store::save($u,['type'=>'portrait','portrait'=>'portrait-02']);
add_user_to_blog($two,$u,'subscriber'); switch_to_blog($two);
$m=Monogram::validate('ZZ','#1f3a5f','#ffffff','sans'); $f=Monogram::render($m);
Store::save($u,['type'=>'monogram','files'=>$f]+$m); $url=get_avatar_url($u);
$ok('second site has its own avatar in its own uploads folder',str_contains($url,"/sites/$two/dsd-works-avatars/monogram-")); $p=wp_upload_dir()['basedir'].'/'.$f[96];
restore_current_blog();
$ok('first site keeps its avatar',str_contains(get_avatar_url($u),'portrait-02'));
require_once ABSPATH.'wp-admin/includes/user.php';
remove_user_from_blog($u,$two); $ok('removing the user from site two removes only that avatar',!is_file($p)&&str_contains(get_avatar_url($u),'portrait-02'));
Store::reset($u);
