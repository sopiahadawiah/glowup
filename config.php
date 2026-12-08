<?php
// Laragon default: user root, tanpa password. Ubah jika berbeda.
// Laragon default: user root, tanpa password. Ubah jika berbeda.
try{
  $db=new PDO('mysql:host=127.0.0.1;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
  $db->exec("CREATE DATABASE IF NOT EXISTS glowup CHARACTER SET utf8mb4");
  $db->exec("USE glowup");
  // Buat tabel otomatis jika belum ada (tidak perlu import manual)
  if(!$db->query("SHOW TABLES LIKE 'users'")->fetch())$db->exec(file_get_contents(__DIR__.'/database.sql'));
  // Migrasi: portofolio, data pembayaran, bukti bayar
  $db->exec("CREATE TABLE IF NOT EXISTS portfolio(id INT AUTO_INCREMENT PRIMARY KEY, mua_id INT NOT NULL, file VARCHAR(120) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(mua_id) REFERENCES mua_profiles(id) ON DELETE CASCADE)");
  foreach(['mua_profiles'=>['bank_name'=>'VARCHAR(40)','bank_account'=>'VARCHAR(40)','bank_holder'=>'VARCHAR(80)','qris_file'=>'VARCHAR(120)'],'bookings'=>['pay_proof'=>'VARCHAR(120)']] as $t=>$cols)
    foreach($cols as $c=>$ty)if(!$db->query("SHOW COLUMNS FROM $t LIKE '$c'")->fetch())$db->exec("ALTER TABLE $t ADD $c $ty NULL");
  foreach(['style'=>'VARCHAR(40)','caption'=>'TEXT'] as $c=>$ty)if(!$db->query("SHOW COLUMNS FROM portfolio LIKE '$c'")->fetch())$db->exec("ALTER TABLE portfolio ADD $c $ty NULL");
  // Data rekening contoh untuk akun demo (@glowup.test)
  $db->exec("UPDATE mua_profiles p JOIN users u ON u.id=p.user_id SET p.bank_name='BPD Bali',p.bank_account='0123456789',p.bank_holder=u.name WHERE p.bank_name IS NULL AND u.email LIKE '%@glowup.test'");
}catch(Throwable $e){
  http_response_code(500);header('Content-Type: application/json');
  echo json_encode(['error'=>'Koneksi MySQL gagal: '.$e->getMessage().' (cek MySQL Laragon sudah Start, user/password di config.php)']);exit;
}
function q($sql,$p=[]){global $db;$s=$db->prepare($sql);$s->execute($p);return $s;}
// Seed data demo saat database masih kosong
if(!q("SELECT COUNT(*) c FROM users")->fetch()['c']){
  $h=password_hash('admin123',PASSWORD_DEFAULT);
  q("INSERT INTO users(name,email,password,role) VALUES('Admin GlowUp','admin@glowup.test',?, 'admin')",[$h]);
  $h=password_hash('password123',PASSWORD_DEFAULT);
  $m=[['Ayu Lestari','ayu@glowup.test','Singaraja','Natural Makeup,Korean Makeup,Graduation Makeup',350000,280000,'MUA wisuda & natural look, 5 tahun pengalaman.'],
      ['Dewi Anjani','dewi@glowup.test','Denpasar','Bridal Makeup,Traditional Makeup,Soft Glam',900000,750000,'Spesialis pengantin dan riasan adat Bali.'],
      ['Rara Putri','rara@glowup.test','Lovina','Bold Glam,Party Makeup,Soft Glam',400000,300000,'Riasan pesta tegas dan glamor.']];
  foreach($m as $r){q("INSERT INTO users(name,email,password,role) VALUES(?,?,?,'mua')",[$r[0],$r[1],$h]);
    q("INSERT INTO mua_profiles(user_id,city,styles,price,min_price,bio,verified) VALUES(?,?,?,?,?,?,1)",[$db->lastInsertId(),$r[2],$r[3],$r[4],$r[5],$r[6]]);}
  q("INSERT INTO users(name,email,password) VALUES('Customer Demo','customer@glowup.test',?)",[$h]);
}
