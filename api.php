<?php
ini_set('display_errors',0);session_start(); header('Content-Type: application/json');
set_exception_handler(function($e){http_response_code(500);echo json_encode(['error'=>'Error server: '.$e->getMessage()]);});
require 'config.php';
$in=array_merge($_GET,$_POST,json_decode(file_get_contents('php://input'),true)?:[]);
if(empty($_POST)&&empty($_FILES)&&($_SERVER['CONTENT_LENGTH']??0)>0&&stripos($_SERVER['CONTENT_TYPE']??'','multipart')!==false)out(['error'=>'Ukuran total foto terlalu besar. Kurangi jumlah atau ukuran foto.'],400);
function out($d,$c=200){http_response_code($c);echo json_encode($d);exit;}
function err($m){out(['error'=>$m],400);}
function need($role){if(empty($_SESSION['uid']))out(['error'=>'Silakan login dulu.'],401);if($role&&$_SESSION['role']!==$role)out(['error'=>'Akses ditolak.'],403);}
function files($k){$o=[];if(empty($_FILES[$k]))return $o;$f=$_FILES[$k];
  if(is_array($f['name'])){foreach($f['name'] as $i=>$_)$o[]=['tmp_name'=>$f['tmp_name'][$i],'size'=>$f['size'][$i],'error'=>$f['error'][$i]];}else$o[]=$f;return $o;}
function ok_files($k){return array_values(array_filter(files($k),fn($f)=>$f['error']===UPLOAD_ERR_OK));}
function img_ext($f){if($f['size']>4*1024*1024)err('Setiap foto maksimal 4 MB.');$i=@getimagesize($f['tmp_name']);
  $e=[IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp'][$i[2]??0]??null;if(!$e)err('File harus berupa gambar JPG, PNG, atau WEBP.');return $e;}
function save_img($f){$e=img_ext($f);$d=__DIR__.'/uploads';if(!is_dir($d))mkdir($d,0777,true);$n=bin2hex(random_bytes(8)).".$e";
  if(!move_uploaded_file($f['tmp_name'],"$d/$n"))err('Gagal menyimpan foto. Pastikan folder uploads bisa ditulis.');return "uploads/$n";}
const STYLES=['Natural Makeup','Korean Makeup','Soft Glam','Bold Glam','Bridal Makeup','Graduation Makeup','Party Makeup','Traditional Makeup'];
function style_check($ph){$st=(array)($GLOBALS['in']['pstyle']??[]);foreach($ph as $i=>$_)if(!in_array($st[$i]??'',STYLES))err('Pilih keterangan style makeup untuk setiap foto.');}
function add_photos($pid,$ph){$c=(array)($GLOBALS['in']['pcap']??[]);$st=(array)($GLOBALS['in']['pstyle']??[]);
  foreach($ph as $i=>$f)q("INSERT INTO portfolio(mua_id,file,style,caption) VALUES(?,?,?,?)",[$pid,save_img($f),$st[$i],trim($c[$i]??'')]);}
function pub($m){unset($m['bank_name'],$m['bank_account'],$m['bank_holder'],$m['qris_file']);return $m;}
$a=$in['action']??'';
$base="SELECT p.*,u.name,(SELECT ROUND(AVG(rating),1) FROM reviews WHERE mua_id=p.id) rating,(SELECT COUNT(*) FROM reviews WHERE mua_id=p.id) reviews,(SELECT file FROM portfolio WHERE mua_id=p.id ORDER BY id LIMIT 1) cover FROM mua_profiles p JOIN users u ON u.id=p.user_id";

if($a==='register'){
  $r=($in['role']??'')==='mua'?'mua':'customer';
  if(!trim($in['name']??'')||!filter_var($in['email']??'',FILTER_VALIDATE_EMAIL)||strlen($in['password']??'')<6)err('Isi nama, email valid, dan password minimal 6 karakter.');
  if(q("SELECT 1 FROM users WHERE email=?",[$in['email']])->fetch())err('Email sudah terdaftar.');
  if($r==='mua'){
    $price=(int)($in['price']??0);$min=(int)($in['min_price']??0);$styles=(array)($in['st']??[]);
    if($price<=0||$min<=0||$min>$price||empty($in['city'])||!$styles)err('Lengkapi daerah, style, harga, dan harga minimum (tidak boleh melebihi harga).');
    $ph=ok_files('photos');if(!$ph)err('Unggah minimal 1 foto hasil makeup.');if(count($ph)>8)err('Maksimal 8 foto saat mendaftar.');
    foreach($ph as $f)img_ext($f);style_check($ph);
    $qf=ok_files('qris');$qf=$qf?$qf[0]:null;if($qf)img_ext($qf);
    $bn=trim($in['bank_name']??'');$ba=trim($in['bank_account']??'');$bh=trim($in['bank_holder']??'');
    if(!($bn&&$ba&&$bh)&&!$qf)err('Isi data rekening lengkap atau unggah QRIS agar pelanggan bisa membayar.');
    q("INSERT INTO users(name,email,password,role) VALUES(?,?,?, 'mua')",[trim($in['name']),$in['email'],password_hash($in['password'],PASSWORD_DEFAULT)]);
    $uid=$db->lastInsertId();
    q("INSERT INTO mua_profiles(user_id,city,styles,price,min_price,bio,bank_name,bank_account,bank_holder,qris_file) VALUES(?,?,?,?,?,?,?,?,?,?)",
      [$uid,$in['city'],implode(',',$styles),$price,$min,$in['bio']??'',$bn?:null,$ba?:null,$bh?:null,$qf?save_img($qf):null]);
    $pid=$db->lastInsertId();add_photos($pid,$ph);
    out(['ok'=>1,'msg'=>'Akun MUA dibuat. Login dengan email dan password tadi; profil tampil di Explore setelah diverifikasi admin.']);
  }
  q("INSERT INTO users(name,email,password,role) VALUES(?,?,?, 'customer')",[trim($in['name']),$in['email'],password_hash($in['password'],PASSWORD_DEFAULT)]);
  $_SESSION['uid']=$db->lastInsertId();$_SESSION['role']='customer';out(['ok'=>1]);
}
if($a==='login'){
  $u=q("SELECT * FROM users WHERE email=?",[$in['email']??''])->fetch();
  if(!$u||!password_verify($in['password']??'',$u['password']))err('Email atau password salah.');
  $_SESSION['uid']=$u['id'];$_SESSION['role']=$u['role'];out(['ok'=>1]);
}
if($a==='logout'){session_destroy();out(['ok'=>1]);}
if($a==='me'){
  if(empty($_SESSION['uid']))out(['user'=>null]);
  $u=q("SELECT id,name,role FROM users WHERE id=?",[$_SESSION['uid']])->fetch();
  if($u['role']==='mua')$u['verified']=(int)(q("SELECT verified FROM mua_profiles WHERE user_id=?",[$u['id']])->fetch()['verified']??0);out(['user'=>$u]);
}
if($a==='muas'){
  $w=["p.verified=1"];$p=[];
  if(!empty($in['q'])){$w[]="u.name LIKE ?";$p[]="%{$in['q']}%";}
  if(!empty($in['style'])){$w[]="FIND_IN_SET(?,p.styles)";$p[]=$in['style'];}
  if(!empty($in['city'])){$w[]="p.city=?";$p[]=$in['city'];}
  if(!empty($in['max']))   {$w[]="p.price<=?";$p[]=(int)$in['max'];}
  $o=['price'=>'p.price ASC','rating'=>'rating DESC'][$in['sort']??'']??'p.id DESC';
  out(['muas'=>array_map('pub',q("$base WHERE ".implode(' AND ',$w)." ORDER BY $o",$p)->fetchAll())]);
}
if($a==='mua'){
  $m=q("$base WHERE p.id=?",[(int)$in['id']])->fetch();if(!$m)err('MUA tidak ditemukan.');
  $m['review_list']=q("SELECT r.rating,r.comment,u.name FROM reviews r JOIN users u ON u.id=r.customer_id WHERE r.mua_id=? ORDER BY r.id DESC",[$m['id']])->fetchAll();
  $m['busy']=q("SELECT date,TIME_FORMAT(start_time,'%H:%i') start,duration FROM bookings WHERE mua_id=? AND status<>'cancelled' AND date>=CURDATE() ORDER BY date,start_time",[$m['id']])->fetchAll();
  $m['photos']=q("SELECT id,file,style,caption FROM portfolio WHERE mua_id=? ORDER BY id DESC",[$m['id']])->fetchAll();
  out(pub($m));
}
if($a==='book'){
  need('customer');
  $m=q("SELECT * FROM mua_profiles WHERE id=? AND verified=1",[(int)($in['mua_id']??0)])->fetch();if(!$m)err('MUA tidak tersedia.');
  $date=$in['date']??'';$t=$in['start']??'';$dur=max(30,(int)($in['duration']??90));
  if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||$date<date('Y-m-d')||!preg_match('/^\d{2}:\d{2}$/',$t))err('Pilih tanggal (tidak boleh lewat) dan jam yang valid.');
  if(!in_array($in['style']??'',explode(',',$m['styles'])))err('MUA ini tidak melayani style tersebut.');
  if(empty(trim($in['address']??'')))err('Alamat lokasi wajib diisi.');
  $ns=(int)substr($t,0,2)*60+(int)substr($t,3,2);$ne=$ns+$dur;
  // Cek bentrok + buffer perjalanan 30 menit
  $c=q("SELECT 1 FROM bookings WHERE mua_id=? AND date=? AND status<>'cancelled' AND TIME_TO_SEC(start_time)/60 < ? AND TIME_TO_SEC(start_time)/60+duration+30 > ?",[$m['id'],$date,$ne+30,$ns])->fetch();
  if($c)err('Jadwal bentrok dengan pesanan lain. Pilih jam berbeda (ada jeda perjalanan 30 menit).');
  $offer=(int)($in['offer']??0);$status='pending';
  if($offer&&$offer<$m['price']){if($offer<$m['min_price'])err('Penawaran di bawah batas minimum MUA.');$status='negotiation';}
  q("INSERT INTO bookings(customer_id,mua_id,style,date,start_time,duration,address,price,status) VALUES(?,?,?,?,?,?,?,?,?)",[$_SESSION['uid'],$m['id'],$in['style'],$date,$t,$dur,trim($in['address']),$m['price'],$status]);
  if($status==='negotiation')q("INSERT INTO negotiations(booking_id,by_role,amount) VALUES(?, 'customer',?)",[$db->lastInsertId(),$offer]);
  out(['ok'=>1]);
}
if($a==='bookings'){
  need(null);$r=$_SESSION['role'];
  if($r==='mua'){$pid=q("SELECT id FROM mua_profiles WHERE user_id=?",[$_SESSION['uid']])->fetch()['id'];$w="b.mua_id=$pid";}
  elseif($r==='customer')$w="b.customer_id=".(int)$_SESSION['uid'];else err('Tidak berlaku.');
  $rows=q("SELECT b.*,cu.name customer_name,mu.name mua_name,p.min_price,(SELECT COUNT(*) FROM reviews WHERE booking_id=b.id) reviewed FROM bookings b JOIN users cu ON cu.id=b.customer_id JOIN mua_profiles p ON p.id=b.mua_id JOIN users mu ON mu.id=p.user_id WHERE $w ORDER BY b.date DESC,b.start_time DESC")->fetchAll();
  foreach($rows as &$b){$b['negs']=q("SELECT by_role,amount FROM negotiations WHERE booking_id=? ORDER BY id",[$b['id']])->fetchAll();$b['last']=$b['negs']?end($b['negs']):null;}
  out(['bookings'=>$rows]);
}
if($a==='respond'){
  need(null);$r=$_SESSION['role'];
  $b=q("SELECT b.*,p.user_id mua_uid,p.min_price FROM bookings b JOIN mua_profiles p ON p.id=b.mua_id WHERE b.id=?",[(int)$in['id']])->fetch();
  if(!$b||!(($r==='mua'&&$b['mua_uid']==$_SESSION['uid'])||($r==='customer'&&$b['customer_id']==$_SESSION['uid'])))err('Pesanan tidak ditemukan.');
  if(!in_array($b['status'],['pending','negotiation']))err('Pesanan ini sudah tidak bisa dinegosiasikan.');
  $last=q("SELECT * FROM negotiations WHERE booking_id=? ORDER BY id DESC LIMIT 1",[$b['id']])->fetch();
  $act=$in['act']??'';
  if($act==='reject'){q("UPDATE bookings SET status='cancelled' WHERE id=?",[$b['id']]);out(['ok'=>1]);}
  if($act==='accept'){
    if($last&&$last['by_role']===$r)err('Menunggu respon pihak lain.');
    if($r==='customer'&&!$last)err('Hanya MUA yang bisa menyetujui pesanan baru.');
    q("UPDATE bookings SET status='waiting_payment',price=? WHERE id=?",[$last?$last['amount']:$b['price'],$b['id']]);out(['ok'=>1]);
  }
  if($act==='counter'){
    if($last&&$last['by_role']===$r)err('Menunggu respon pihak lain.');
    $amt=(int)($in['amount']??0);
    if($amt<$b['min_price'])err('Harga tidak boleh di bawah batas minimum MUA (Rp'.number_format($b['min_price'],0,',','.').').');
    if($amt>$b['price'])err('Harga tidak boleh melebihi harga awal.');
    q("INSERT INTO negotiations(booking_id,by_role,amount) VALUES(?,?,?)",[$b['id'],$r,$amt]);
    q("UPDATE bookings SET status='negotiation' WHERE id=?",[$b['id']]);out(['ok'=>1]);
  }
  err('Aksi tidak dikenal.');
}
if($a==='pay_info'){
  need('customer');
  $b=q("SELECT b.price,p.bank_name,p.bank_account,p.bank_holder,p.qris_file FROM bookings b JOIN mua_profiles p ON p.id=b.mua_id WHERE b.id=? AND b.customer_id=? AND b.status='waiting_payment'",[(int)($in['id']??0),$_SESSION['uid']])->fetch();
  $b?out($b):err('Pesanan ini tidak sedang menunggu pembayaran.');
}
if($a==='pay'){
  need('customer');
  $m=$in['method']??'';if(!in_array($m,['Transfer Bank','QRIS']))err('Pilih Transfer Bank atau QRIS.');
  $b=q("SELECT * FROM bookings WHERE id=? AND customer_id=? AND status='waiting_payment'",[(int)($in['id']??0),$_SESSION['uid']])->fetch();if(!$b)err('Pembayaran gagal diproses.');
  $f=ok_files('proof');$proof=null;if($f){img_ext($f[0]);$proof=save_img($f[0]);}
  q("UPDATE bookings SET status='confirmed',paid=1,pay_method=?,pay_proof=? WHERE id=?",[$m,$proof,$b['id']]);out(['ok'=>1]);
}
if($a==='complete'){
  need('mua');
  $n=q("UPDATE bookings b JOIN mua_profiles p ON p.id=b.mua_id SET b.status='completed' WHERE b.id=? AND p.user_id=? AND b.status='confirmed'",[(int)$in['id'],$_SESSION['uid']])->rowCount();
  $n?out(['ok'=>1]):err('Tidak bisa diselesaikan.');
}
if($a==='review'){
  need('customer');
  $b=q("SELECT * FROM bookings WHERE id=? AND customer_id=? AND status='completed'",[(int)$in['id'],$_SESSION['uid']])->fetch();
  $rt=(int)($in['rating']??0);if(!$b||$rt<1||$rt>5)err('Ulasan tidak valid.');
  if(q("SELECT 1 FROM reviews WHERE booking_id=?",[$b['id']])->fetch())err('Sudah diulas.');
  q("INSERT INTO reviews(booking_id,mua_id,customer_id,rating,comment) VALUES(?,?,?,?,?)",[$b['id'],$b['mua_id'],$_SESSION['uid'],$rt,trim($in['comment']??'')]);out(['ok'=>1]);
}
if($a==='admin'){
  need('admin');
  if(!empty($in['verify']))q("UPDATE mua_profiles SET verified=? WHERE id=?",[(int)($in['ok']??1),(int)$in['verify']]);
  out(['stats'=>q("SELECT (SELECT COUNT(*) FROM users WHERE role='customer') customers,(SELECT COUNT(*) FROM mua_profiles WHERE verified=1) muas,(SELECT COUNT(*) FROM bookings) bookings,(SELECT COALESCE(SUM(price),0) FROM bookings WHERE paid=1) revenue")->fetch(),
    'muas'=>array_map('pub',q("$base ORDER BY p.verified,p.id DESC")->fetchAll())]);
}
if($a==='gallery'){
  out(['photos'=>q("SELECT pf.file,u.name,p.id mua_id,p.city FROM portfolio pf JOIN mua_profiles p ON p.id=pf.mua_id JOIN users u ON u.id=p.user_id WHERE p.verified=1 ORDER BY pf.id DESC LIMIT 12")->fetchAll()]);
}
if($a==='my_profile'){
  need('mua');$p=q("SELECT id,bank_name,bank_account,bank_holder,qris_file FROM mua_profiles WHERE user_id=?",[$_SESSION['uid']])->fetch();
  $p['photos']=q("SELECT id,file,style,caption FROM portfolio WHERE mua_id=? ORDER BY id DESC",[$p['id']])->fetchAll();out($p);
}
if($a==='mua_update'){
  need('mua');$p=q("SELECT id FROM mua_profiles WHERE user_id=?",[$_SESSION['uid']])->fetch();
  $ph=ok_files('photos');foreach($ph as $f)img_ext($f);style_check($ph);$qf=ok_files('qris');$qf=$qf?$qf[0]:null;if($qf)img_ext($qf);
  q("UPDATE mua_profiles SET bank_name=?,bank_account=?,bank_holder=? WHERE id=?",[trim($in['bank_name']??'')?:null,trim($in['bank_account']??'')?:null,trim($in['bank_holder']??'')?:null,$p['id']]);
  if($qf)q("UPDATE mua_profiles SET qris_file=? WHERE id=?",[save_img($qf),$p['id']]);
  add_photos($p['id'],$ph);out(['ok'=>1]);
}
if($a==='del_photo'){
  need('mua');$p=q("SELECT id FROM mua_profiles WHERE user_id=?",[$_SESSION['uid']])->fetch();
  if(q("SELECT COUNT(*) c FROM portfolio WHERE mua_id=?",[$p['id']])->fetch()['c']<=1)err('Minimal harus ada 1 foto hasil makeup.');
  q("DELETE FROM portfolio WHERE id=? AND mua_id=?",[(int)($in['id']??0),$p['id']]);out(['ok'=>1]);
}
if($a==='edit_photo'){
  need('mua');$p=q("SELECT id FROM mua_profiles WHERE user_id=?",[$_SESSION['uid']])->fetch();
  if(!in_array($in['style']??'',STYLES))err('Pilih style makeup.');
  q("UPDATE portfolio SET style=?,caption=? WHERE id=? AND mua_id=?",[$in['style'],trim($in['caption']??''),(int)($in['id']??0),$p['id']]);out(['ok'=>1]);
}
err('Aksi tidak dikenal.');
