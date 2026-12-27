"""Acceptance tests over HTTP and WP-CLI against a disposable WordPress site.

usage: acceptance.py BASE_URL WP_DIR WP_COMMAND...
The site needs users admin, ed (editor), sub (subscriber) and cjk, all with password "pass".
"""
import io, json, re, subprocess, sys, os
import requests, piexif
from PIL import Image

BASE, DIR, WP = sys.argv[1], sys.argv[2], sys.argv[3:]
results = []

def check(name, ok, info=''):
    results.append(bool(ok))
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else f'   [{str(info)[:400]}]'), flush=True)

def wp(*a, ok=True):
    r = subprocess.run([*WP, f'--path={DIR}', *a], capture_output=True, text=True)
    if ok and r.returncode: raise SystemExit(f'wp {a}: {r.stdout} {r.stderr}')
    return r.stdout.strip()

def ev(code):
    out = wp('eval', 'echo "@@" . json_encode( (function(){' + code + '})() );')
    return json.loads(out.split('@@', 1)[1])

class User:
    def __init__(s, name):
        s.s = requests.Session(); s.s.trust_env = False
        s.s.get(BASE + '/wp-login.php')
        s.s.post(BASE + '/wp-login.php', data=dict(log=name, pwd='pass', testcookie=1))
        s.nonce = s.s.get(BASE + '/wp-admin/admin-ajax.php?action=rest-nonce').text
        s.id = IDS[name]
    def call(s, method, uid, data=None, files=None, nonce=None):
        r = s.s.request(method, f'{BASE}/?rest_route=/dsdw-avatar/v1/users/{uid}', data=data, files=files,
                        headers={'X-WP-Nonce': s.nonce if nonce is None else nonce} if nonce != '' else {})
        try: j = r.json()
        except Exception: j = {'code': 'NOT JSON', 'body': r.text[:300]}
        return r.status_code, j
    def photo(s, blob, name='me.jpg', mime='image/jpeg', uid=None, **crop):
        return s.call('POST', uid or s.id, dict(type='photo', **crop), {'photo': (name, blob, mime)})
    def get(s, path): return s.s.get(BASE + path).text

anon = requests.Session(); anon.trust_env = False
fetch = lambda url: anon.get(url)
def img(w, h, fmt='JPEG', color=(200, 40, 40), **kw):
    b = io.BytesIO(); Image.new('RGB' if fmt == 'JPEG' else 'RGBA', (w, h), color).save(b, fmt, **kw); return b.getvalue()

log = f'{DIR}/wp-content/debug.log'
if os.path.exists(log): os.remove(log)
IDS = {u['user_login']: int(u['ID']) for u in json.loads(wp('user', 'list', '--format=json', '--fields=ID,user_login'))}
ev("delete_option('dsdw_avatar_settings'); foreach(get_users(['blog_id'=>0]) as $u){ DSDWorks\\AvatarManager\\Store::forget_user($u->ID);} DSDWorks\\AvatarManager\\Auto_Monograms::schedule(); return 1;")
wp('cron', 'event', 'run', 'dsdw_avatar_draw_monograms')
FOLDER = ev("return wp_upload_dir()['basedir'].'/dsd-works-avatars';")
A, E, S = User('admin'), User('ed'), User('sub')
print(wp('eval', 'echo "WordPress ", get_bloginfo("version"), ", PHP ", PHP_VERSION, ", multisite: ", is_multisite() ? "yes" : "no";'))

# --- defaults -----------------------------------------------------------------------------------
url = lambda who, size=96: ev(f"return get_avatar_url({who if isinstance(who, int) else json.dumps(who)}, ['size'=>{size}]);")
check('new user defaults to initials monogram', '/monogram-' in url(S.id) and fetch(url(S.id)).status_code == 200, url(S.id))
check('John Smith gives JS', ev(f"return DSDWorks\\AvatarManager\\Monogram::from_user(get_userdata({S.id}));") == 'JS')
check('undrawable name falls back to neutral icon', '/neutral-' in url(IDS['cjk']))
check('unknown user, unknown email and hash are neutral', all('/neutral-' in url(x) for x in (999999, 'no@body.test', '0' * 32 + '@md5.gravatar.com')))
new = ev("$i=wp_insert_user(['user_login'=>'fresh'.wp_rand(),'user_pass'=>'x','user_email'=>wp_rand().'@e.test','display_name'=>'Élodie Žák']); return [$i,get_avatar_url($i),DSDWorks\\AvatarManager\\Monogram::from_user(get_userdata($i))];")
check('sign-up draws a monogram at once', '/monogram-' in new[1] and new[2] == 'ÉŽ', new)
auto = ev(f"$a=get_user_option('dsdw_avatar_auto',{new[0]}); wp_update_user(['ID'=>{new[0]},'display_name'=>'Zoe']); $b=get_user_option('dsdw_avatar_auto',{new[0]}); return [$a,$b];")
check('renaming redraws it and removes the old files', auto[1]['initials'] == 'Z' and not any(os.path.exists(f'{os.path.dirname(FOLDER)}/{f}') for f in auto[0]['files'].values()), auto)
for d, want in (('assigned', '/portraits/portrait-'), ('portrait', '/portraits/portrait-07'), ('neutral', '/neutral-')):
    ev(f"update_option('dsdw_avatar_settings',['default'=>'{d}','default_portrait'=>'portrait-07']+DSDWorks\\AvatarManager\\Settings::defaults()); return 1;")
    check(f'default "{d}"', want in url(S.id), url(S.id))
ev("delete_option('dsdw_avatar_settings'); return 1;")

# --- portrait and permissions -------------------------------------------------------------------
code, j = S.call('POST', S.id, dict(type='portrait', portrait='portrait-03'))
check('subscriber saves a portrait', code == 200 and 'portrait-03' in j['url'], j)
check('portrait renders through get_avatar_url', 'portrait-03-96' in url(S.id))
for size, want in ((16, 48), (48, 48), (49, 96), (300, 512), (2000, 512)):
    check(f'size {size} uses the {want}px file', f'-{want}.png' in url(S.id, size))
html = ev(f"return get_avatar({S.id},64,'','Alt \\\"<b>','' ?: ['class'=>'mine']);")
check('get_avatar keeps size, alt and classes', "height='64'" in html and "class='avatar avatar-64 photo mine'" in html and '&quot;&lt;b&gt;' in html and '2x' in html, html)
check('force_default skips the choice', 'portrait-03' not in ev(f"return get_avatar_url({S.id},['force_default'=>true]);"))
for bad in ('portrait-13', 'portrait-00', '../../../wp-config', '<script>', '', 'portrait-01\n'):
    code, j = S.call('POST', S.id, dict(type='portrait', portrait=bad)); check(f'invalid portrait {bad!r} refused', code == 400, (code, j))
check('invalid type refused', S.call('POST', S.id, dict(type='url'))[0] == 400)
check('subscriber cannot edit admin', S.call('POST', A.id, dict(type='portrait', portrait='portrait-01'))[0] == 403)
check('subscriber cannot reset admin', S.call('DELETE', A.id)[0] == 403)
check('editor cannot edit subscriber', E.call('POST', S.id, dict(type='portrait', portrait='portrait-01'))[0] == 403)
check('editor edits self', E.call('POST', E.id, dict(type='portrait', portrait='portrait-05'))[0] == 200)
check('admin edits subscriber', A.call('POST', S.id, dict(type='portrait', portrait='portrait-04'))[0] == 200)
check('admin, unknown user refused', A.call('POST', 999999, dict(type='portrait', portrait='portrait-04'))[0] in (403, 404))
check('forged nonce refused', S.call('POST', S.id, dict(type='portrait', portrait='portrait-01'), nonce='abc123')[0] == 403)
check('missing nonce refused', S.call('POST', S.id, dict(type='portrait', portrait='portrait-01'), nonce='')[0] == 401)
check('logged out refused', anon.post(f'{BASE}/?rest_route=/dsdw-avatar/v1/users/{S.id}', data=dict(type='portrait', portrait='portrait-01')).status_code == 401)
check('refused requests changed nothing', 'portrait-04' in url(S.id))

# --- monogram -----------------------------------------------------------------------------------
mono = lambda who=S, **k: who.call('POST', who.id, dict(dict(type='monogram', initials='AB', background='#1f3a5f', color='#ffffff', style='serif'), **k))
code, j = mono(); r = fetch(j.get('url', BASE)); im = Image.open(io.BytesIO(r.content)).convert('RGB') if code == 200 else None
check('monogram saves as local PNG', code == 200 and im.size == (512, 512) and im.getpixel((2, 2)) == (0x1f, 0x3a, 0x5f), (code, j))
check('monogram has letters', im and sum(1 for p in im.get_flattened_data() if p == (255, 255, 255)) > 5000)
for t in ('Ω', 'жЩ', 'É1', 'A&B', '<b>', 'e\u0301', 'Việ'):
    code, j = mono(initials=t); check(f'initials {t!r} accepted', code == 200, (code, j))
for t in ('', '   ', 'ABCD', '😀', '山', 'A B', 'a\u200bb', '<script>alert(1)</script>', '&#65;', '\x00'):
    code, j = mono(initials=t); check(f'initials {t!r} refused', code == 400, (code, j))
check('low contrast refused', mono(background='#777777', color='#888888')[1]['code'] == 'dsdw_contrast')
for k, v in (('style', '../../x'), ('color', 'red'), ('background', '#fff;url(x)'), ('color', '#ffffff"><script>')):
    check(f'bad {k} {v!r} refused', mono(**{k: v})[0] == 400)
mono(initials='<b>')
page = S.get('/wp-admin/profile.php')
check('saved initials are escaped on the profile', 'value="&lt;b&gt;"' in page and 'Monogram: &lt;b&gt;' in page)

# --- photo --------------------------------------------------------------------------------------
files = lambda: set(os.listdir(FOLDER))
atts = lambda: ev("return array_map('intval', get_posts(['post_type'=>'attachment','post_status'=>'any','numberposts'=>-1,'fields'=>'ids']));")
foreign = ev("$p=wp_upload_dir()['path'].'/keep.jpg'; copy(ABSPATH.'wp-admin/images/w-logo-blue.png',$p); return wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>'keep','post_status'=>'inherit'],$p);")
before_mono = ev(f"return get_user_option('dsdw_avatar',{S.id});")['files'].values()
# top half red, bottom blue, stored rotated by 90 degrees with orientation 6
upright = Image.new('RGB', (600, 1200), (220, 0, 0)); upright.paste((0, 0, 220), (0, 600, 600, 1200))
exif = piexif.dump({'0th': {piexif.ImageIFD.Orientation: 6, piexif.ImageIFD.Make: b'SECRETCAM'}, 'GPS': {piexif.GPSIFD.GPSLatitude: ((41, 1), (52, 1), (0, 1)), piexif.GPSIFD.GPSLatitudeRef: b'N'}})
b = io.BytesIO(); upright.rotate(90, expand=True).save(b, 'JPEG', exif=exif, comment=b'<?php echo 1; ?>', quality=95); shot = b.getvalue()
code, j = S.photo(shot, crop_x=0, crop_y=0, crop_size=1)
raw = fetch(j['url']).content if code == 200 else b''
top = Image.open(io.BytesIO(raw)) if raw else None
check('rotated phone photo is upright and cropped at the top', top and top.size == (512, 512) and top.getpixel((256, 480))[0] > 150 and top.getpixel((256, 20))[0] > 150, (code, j))
code, j = S.photo(shot, crop_x=0, crop_y=0.5, crop_size=1); raw = fetch(j['url']).content
check('crop position is honored', Image.open(io.BytesIO(raw)).getpixel((256, 20))[2] > 150, j)
mine = ev(f"return get_user_option('dsdw_avatar',{S.id});")
check('all five sizes stored', sorted(map(int, mine['files'])) == [48, 96, 192, 256, 512], mine)
blobs = b''.join(open(f'{os.path.dirname(FOLDER)}/{f}', 'rb').read() for f in mine['files'].values())
check('metadata and embedded code removed', not any(x in blobs for x in (b'Exif', b'SECRETCAM', b'<?php')))
check('replaced monogram files removed', not any(os.path.exists(f'{os.path.dirname(FOLDER)}/{f}') for f in before_mono))
check('one avatar attachment, owned by the user', ev(f"$p=get_posts(['post_type'=>'attachment','post_status'=>'any','meta_key'=>'_dsdw_avatar_owner','numberposts'=>-1]); return count($p)==1 && (int)$p[0]->post_author==={S.id};"))
base_files, base_atts = files(), atts()
bad = {
 'SVG': (b'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'a.svg', 'image/svg+xml'),
 'SVG named jpg': (b'<svg xmlns="http://www.w3.org/2000/svg"/>', 'a.jpg', 'image/jpeg'),
 'PHP named jpg': (b'<?php phpinfo();', 'a.jpg', 'image/jpeg'),
 'JPEG named php': (img(300, 300), 'a.php', 'image/jpeg'),
 'GIF': (img(300, 300, 'GIF'), 'a.gif', 'image/gif'),
 'truncated header': (img(300, 300)[:40], 'a.jpg', 'image/jpeg'),
 'empty file': (b'', 'a.jpg', 'image/jpeg'),
 'too many pixels': (img(4200, 200), 'a.jpg', 'image/jpeg'),
 'tiny photo': (img(60, 60), 'a.jpg', 'image/jpeg'),
}
for name, (blob, fn, mime) in bad.items():
    code, j = S.photo(blob, fn, mime); check(f'{name} refused', 400 <= code < 500 and j['code'].startswith('dsdw_'), (code, j))
ev("update_option('dsdw_avatar_settings',['max_mb'=>1]+DSDWorks\\AvatarManager\\Settings::defaults()); return 1;")
noise = io.BytesIO(); Image.frombytes('RGB', (900, 900), os.urandom(900 * 900 * 3)).save(noise, 'PNG')
code, j = S.photo(noise.getvalue(), 'big.png', 'image/png'); check('oversized upload refused', code == 413, (code, j))
check('no file refused', S.call('POST', S.id, dict(type='photo'))[1]['code'] == 'dsdw_no_photo')
check('array of files refused', 400 <= S.call('POST', S.id, dict(type='photo'), [('photo[]', ('a.jpg', img(300, 300), 'image/jpeg'))])[0] < 500)
check('cross-user photo refused', S.photo(img(300, 300), uid=A.id)[0] == 403)
check('refused uploads left nothing behind', files() == base_files and atts() == base_atts, files() ^ base_files)
ev("update_option('dsdw_avatar_settings',['choices'=>['portrait']]+DSDWorks\\AvatarManager\\Settings::defaults()); return 1;")
check('choice turned off is refused', S.photo(img(300, 300))[0] == 403 and mono()[0] == 403)
check('saved photo survives turning photos off', '/photo-' in url(S.id))
ev("delete_option('dsdw_avatar_settings'); return 1;")
code, j = S.photo(img(300, 300, 'PNG', (0, 200, 0, 0)), '../../evil name.png', 'image/png')
check('transparent PNG with a path in its name', code == 200 and '/dsd-works-avatars/photo-' in j['url'] and 'evil' not in j['url'], (code, j))
code, j = S.photo(img(300, 300, 'WEBP', (0, 200, 0, 255)), 'a.webp', 'image/webp'); check('WebP accepted', code == 200 and fetch(j['url']).status_code == 200, (code, j))
check('replacing keeps one attachment', len(atts()) == len(base_atts), atts())

# --- missing files, deletion --------------------------------------------------------------------
att = ev(f"return get_user_option('dsdw_avatar',{S.id})['attachment'];")
check('missing files fall back', '/monogram-' in ev(f"foreach(get_user_option('dsdw_avatar',{S.id})['files'] as $f) unlink(wp_upload_dir()['basedir'].'/'.$f); return get_avatar_url({S.id});"))
wp('post', 'delete', str(att), '--force')
check('deleting the attachment clears the choice', ev(f"return get_user_option('dsdw_avatar',{S.id});") is False)
S.photo(img(300, 300)); S.call('DELETE', S.id)
check('reset removes files, keeps unrelated media', '/monogram-' in url(S.id) and atts() == [foreign] and not [f for f in files() if f.startswith('photo-')], (atts(), files()))
check('tampered file paths are ignored', ev(f"update_user_option({S.id},'dsdw_avatar',['type'=>'photo','files'=>[512=>'../../wp-config.php',96=>'dsd-works-avatars/../x.png']]); $u=get_avatar_url({S.id}); DSDWorks\\AvatarManager\\Store::reset({S.id}); return [strpos($u,'/monogram-')!==false, file_exists(ABSPATH.'wp-config.php')];") == [True, True])

# --- comments, pages, REST ----------------------------------------------------------------------
S.call('POST', S.id, dict(type='portrait', portrait='portrait-09'))
post = ev(f"""$p=wp_insert_post(['post_title'=>'T','post_status'=>'publish','post_author'=>{S.id},'post_content'=>'[dsdw_avatar user="author" size="80" alt="me" class="x"]']);
$c=fn($a)=>wp_insert_comment($a+['comment_post_ID'=>$p,'comment_content'=>'hi','comment_approved'=>1]);
return [$p,$c(['comment_author'=>'S','user_id'=>{S.id},'comment_author_email'=>'sub@example.test']),$c(['comment_author'=>'Fake','comment_author_email'=>'sub@example.test']),$c(['comment_author'=>'Anon']),$c(['comment_author'=>'P','comment_type'=>'pingback'])];""")
c = ev(f"return array_map(fn($i)=>get_avatar_url(get_comment($i)),{json.dumps(post[1:])});")
check('comment by a user shows their avatar', 'portrait-09' in c[0])
check('guest using a member email gets neutral', '/neutral-' in c[1] and '/neutral-' in c[2], c)
check('pingback gets no avatar', c[3] is False, c)
check('guest email passed as text by a theme is neutral', '/neutral-' in ev(f"$GLOBALS['comment']=get_comment({post[2]}); return get_avatar_url('sub@example.test');"))
check('member email as text works elsewhere', 'portrait-09' in url('sub@example.test'))
html = anon.get(f'{BASE}/?p={post[0]}').text
check('shortcode renders', re.search(r"<img alt='me'[^>]*portrait-09-96[^>]*avatar-80 photo x", html), html[html.find('entry'):][:300])
check('post page has no Gravatar and no plugin scripts or styles', 'gravatar.com' not in html and 'dsd-works-avatar-manager/assets/js' not in html and 'dsd-works-avatar-manager/assets/css' not in html)
rest = A.s.get(f'{BASE}/?rest_route=/wp/v2/users/{S.id}').json()
check('REST avatar_urls are local', all('portrait-09' in u for u in rest['avatar_urls'].values()), rest)
allp = {p: A.get(p) for p in ('/wp-admin/users.php', '/wp-admin/edit-comments.php', '/wp-admin/profile.php', '/wp-admin/options-discussion.php', '/wp-admin/options-general.php?page=dsd-works-avatar-manager', f'/wp-admin/user-edit.php?user_id={S.id}', '/wp-admin/index.php', '/?rest_route=/wp/v2/comments', '/?rest_route=/wp/v2/users')}
for p, h in allp.items(): check(f'no Gravatar image on {p}', len(h) > 200 and not re.search(r'gravatar\.com\\?/avatar', h), re.findall(r'.{60}gravatar\.com.{40}', h)[:2])
check('editor assets only on profile screens', 'js/editor.js' in allp['/wp-admin/profile.php'] and 'js/editor.js' not in allp['/wp-admin/users.php'] + allp['/wp-admin/index.php'])
check('Discussion keeps the stored default selected', re.search(r"value='mystery'\s+checked", allp['/wp-admin/options-discussion.php']) or re.search(r'value="mystery"\s+checked', allp['/wp-admin/options-discussion.php']))
check('subscriber cannot open settings', 'Default avatar' not in S.get('/wp-admin/options-general.php?page=dsd-works-avatar-manager'))
check('Show Avatars off is respected', ev(f"add_filter('pre_option_show_avatars','__return_zero'); return [get_avatar({S.id}), do_shortcode('[dsdw_avatar user=\"{S.id}\"]')];") == [False, ''])
check('another provider that answers first is left alone', ev(f"add_filter('pre_get_avatar_data',function($a){{$a['url']='http://x.test/o.png';return $a;}},5); return get_avatar_url({S.id});") == 'http://x.test/o.png')
q = ev(f"global $wpdb; get_avatar({S.id}); $n=$wpdb->num_queries; for($i=0;$i<200;$i++) get_avatar({S.id},$i+20); return $wpdb->num_queries-$n;")
check('200 repeated avatars add no queries', q == 0, q)

# --- settings through the real form, privacy, user deletion ---------------------------------------
form = allp['/wp-admin/options-general.php?page=dsd-works-avatar-manager']
nonce = re.search(r'name="_wpnonce" value="(\w+)"', form)[1]; O = 'dsdw_avatar_settings'
A.s.post(BASE + '/wp-admin/options.php', data={'option_page': 'dsdw_avatar', 'action': 'update', '_wpnonce': nonce, O + '[default]': 'portrait', O + '[default_portrait]': 'portrait-99', O + '[choices][]': ['photo', 'evil'], O + '[max_mb]': '999', O + '[max_px]': '-5', O + '[x]': '1'})
s = ev(f"return get_option('{O}');")
check('settings form saves cleaned values', s == dict(default='portrait', default_portrait='portrait-01', choices=['photo'], max_mb=50, max_px=512, cleanup=False), s)
ev(f"delete_option('{O}'); return 1;")
S.photo(img(300, 300))
x = ev("$e=DSDWorks\\AvatarManager\\Privacy::export('sub@example.test'); $r=DSDWorks\\AvatarManager\\Privacy::erase('sub@example.test'); return [$e,$r,DSDWorks\\AvatarManager\\Privacy::export('sub@example.test')];")
check('privacy export and erase', x[0]['data'][0]['data'][0]['value'] == 'Uploaded photo' and x[1]['items_removed'] and x[2]['data'] == [] and atts() == [foreign], x)
gone = ev(f"$i=wp_insert_user(['user_login'=>'gone'.wp_rand(),'user_pass'=>'x','user_email'=>wp_rand().'@g.test','display_name'=>'Gone Soon']); $f=get_user_option('dsdw_avatar_auto',$i)['files']; require_once ABSPATH.'wp-admin/includes/ms.php'; require_once ABSPATH.'wp-admin/includes/user.php'; is_multisite()?wpmu_delete_user($i):wp_delete_user($i,1); return array_filter($f,fn($x)=>is_file(wp_upload_dir()['basedir'].'/'.$x));")
check('deleting a user deletes their files', gone == [], gone)

# --- lifecycle ----------------------------------------------------------------------------------
S.photo(img(300, 300)); n = files()
net = ['--network'] if ev('return is_multisite();') else []
wp('plugin', 'deactivate', 'dsd-works-avatar-manager', *net)
check('deactivated: WordPress default returns, data stays', 'gravatar.com' in url(S.id) and files() == n)
wp('plugin', 'activate', 'dsd-works-avatar-manager', *net)
check('reactivated: avatar is back', '/photo-' in url(S.id))
un = lambda: ev("define('WP_UNINSTALL_PLUGIN','x'); include WP_PLUGIN_DIR.'/dsd-works-avatar-manager/uninstall.php'; global $wpdb; return [(int)$wpdb->get_var(\"select count(*) from $wpdb->usermeta where meta_key like '%dsdw\\_avatar%'\"),(int)$wpdb->get_var(\"select count(*) from $wpdb->options where option_name like 'dsdw\\_%'\")];")
check('uninstall without opt-in keeps data', un()[0] > 0 and files() == n)
ev("foreach(is_multisite()?get_sites(['fields'=>'ids']):[1] as $s){ if(is_multisite()) switch_to_blog($s); update_option('dsdw_avatar_settings',['cleanup'=>true]+DSDWorks\\AvatarManager\\Settings::defaults()); } return 1;")
left = un()
check('uninstall with opt-in removes data, files and folder, not other media', left == [0, 0] and not os.path.exists(FOLDER) and atts() == [foreign], (left, atts()))
ev(f"wp_delete_attachment({foreign},true); wp_delete_post({post[0]},true); return 1;")

text = open(log, errors='replace').read() if os.path.exists(log) else ''
noise_ok = re.compile(r'WordPress\.org|wp_version_check|wp_update_(plugins|themes)')
bad_log = [l for l in text.splitlines() if re.search(r'PHP (Warning|Notice|Fatal|Deprecated|Parse)|^#\d', l) and not noise_ok.search(l)]
check('no PHP errors, warnings or notices logged', not bad_log, bad_log[:3])
print(f'\n{sum(results)} of {len(results)} passed'); sys.exit(0 if all(results) else 1)
