Anggota kelompok

1. Sri Yudhikamulya
2. Chintari Sayra Ardhana
3. Aril Mufathikatus
4. Muhammad Jaffar Assegaf

Cara Run Kodenya
1. Import db_imunisasi_3.sql di phpmyadmin
2. Download Repo sebagai ZIP lalu di extract ke Localhost
3. buat folder baru di mana aja buat store gambar KKnya
4. di httpd.conf tambahkan SetEnv KANCIL_KK_KEY "SXkdZKjnee1MkWOVefL1gtYlDlk3pCqqAYVYiRn4Aho=" sebagai key, dan SetEnv KANCIL_KK_DIR "directory folder yang baru aja dibuat" sebagai directory penyimpanan foto_kk
5. aktifkan laragon/xammp (laragonn recommended)
6. masuk ke localhost/"directory filenya" atau dari ipv4 yang di lihat dari cmd ipconfig (192.168.1.1/"directory filenya" = misalnya)

sandi default
1. pkm0001 123456
2. bdn0002 123456
3. kdr0001 123456
4. ktk0001 123456	

Catatan keamanan
1. Kunci pada langkah 4 adalah kunci DEMO untuk tugas kuliah dan data dummy, supaya penilai bisa menjalankan aplikasi dan membuka data terenkripsi di db_imunisasi_3.sql. Untuk penggunaan nyata, buat kunci acak sendiri (php -r "echo base64_encode(random_bytes(32));") dan jangan dimasukkan ke repository.
2. Nomor KK, foto KK, dan NIK anak dienkripsi AES-256-GCM. NIK disimpan di kolom nik_cipher, nik_iv, nik_tag. Keunikan NIK dijaga oleh kolom nik_hash (HMAC-SHA256, kunci diturunkan dengan HKDF dari KANCIL_KK_KEY), sehingga tidak ada NIK polos di database.
3. db_imunisasi_3.sql sudah berisi NIK terenkripsi. Kalau database lama masih menyimpan NIK polos, import ulang file ini, atau jalankan "php migrasi_nik.php" lalu "php migrasi_nik.php finalisasi" di folder project.
