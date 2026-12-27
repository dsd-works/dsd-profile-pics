import io,re,sys,requests,piexif
from PIL import Image
def run(port,photo_ok):
    s=requests.Session();s.trust_env=False;B=f'http://localhost:{port}'
    # The site lives at :8081, so log in there and reuse the cookies (cookies ignore ports).
    s.get('http://localhost:8081/wp-login.php');s.post('http://localhost:8081/wp-login.php',data=dict(log='ed',pwd='pass',testcookie=1))
    n=s.get(B+'/wp-admin/admin-ajax.php?action=rest-nonce').text;H={'X-WP-Nonce':n}
    uid=s.get(B+'/?rest_route=/wp/v2/users/me',headers=H).json()['id'];R=f'{B}/?rest_route=/dsdw-avatar/v1/users/{uid}'
    r=s.post(R,headers=H,data=dict(type='monogram',initials='AB',background='#1f3a5f',color='#ffffff',style='sans')).json()
    print('PASS' if r.get('code')=='dsdw_no_gd' else 'FAIL',port,'monogram gives a clear message',r.get('code'))
    b=io.BytesIO();Image.new('RGB',(800,600),(200,30,30)).save(b,'JPEG',exif=piexif.dump({'0th':{piexif.ImageIFD.Make:b'SECRETCAM'}}))
    q=s.post(R,headers=H,data=dict(type='photo'),files={'photo':('a.jpg',b.getvalue(),'image/jpeg')});j=q.json()
    if photo_ok:
        im=s.get(j['url']).content; print('PASS' if q.status_code==200 and b'SECRETCAM' not in im and b'Exif' not in im and Image.open(io.BytesIO(im)).size==(512,512) else 'FAIL',port,'photo saved with Imagick, metadata gone',j)
    else: print('PASS' if j.get('code')=='dsdw_photo_type' else 'FAIL',port,'photo refused cleanly',j)
    h=s.get(B+'/wp-admin/profile.php').text; c=re.findall(r'name="dsdw-choice" value="(\w+)"',h); print('PASS' if c==(['photo'] if photo_ok else [])+['portrait'] else 'FAIL',port,'editor offers only what works',c)
    s.delete(R,headers=H)
run(8091,True);run(8092,False)
