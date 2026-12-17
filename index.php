<?php
declare(strict_types=1);
session_start();
require __DIR__ . '/config.php';

const MAX_PHOTO_SIZE = 3 * 1024 * 1024;
const PHOTO_DIR = __DIR__ . '/images';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirectWithMessage(string $message, string $type = 'success'): never
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
    header('Location: index.php');
    exit;
}

function savePhoto(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Foto gagal diunggah. Silakan coba lagi.');
    }
    if ($file['size'] > MAX_PHOTO_SIZE) {
        throw new RuntimeException('Ukuran foto maksimal 3 MB.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Format foto harus JPG, PNG, atau WEBP.');
    }
    if (!is_dir(PHOTO_DIR) && !mkdir(PHOTO_DIR, 0775, true) && !is_dir(PHOTO_DIR)) {
        throw new RuntimeException('Folder images tidak dapat dibuat.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], PHOTO_DIR . '/' . $filename)) {
        throw new RuntimeException('Foto tidak dapat disimpan. Periksa izin folder images.');
    }
    return $filename;
}

function removePhoto(?string $filename): void
{
    if ($filename && basename($filename) === $filename) {
        $path = PHOTO_DIR . '/' . $filename;
        if (is_file($path)) {
            unlink($path);
        }
    }
}

$errorMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('Sesi formulir sudah berakhir. Muat ulang halaman lalu coba lagi.');
        }

        $action = $_POST['action'] ?? '';
        if ($action === 'delete') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id) {
                throw new RuntimeException('Data siswa tidak valid.');
            }
            $statement = $koneksi->prepare('SELECT foto FROM siswa WHERE id = ?');
            $statement->bind_param('i', $id);
            $statement->execute();
            $student = $statement->get_result()->fetch_assoc();
            if (!$student) {
                throw new RuntimeException('Data siswa tidak ditemukan.');
            }
            $statement = $koneksi->prepare('DELETE FROM siswa WHERE id = ?');
            $statement->bind_param('i', $id);
            $statement->execute();
            removePhoto($student['foto']);
            redirectWithMessage('Data siswa berhasil dihapus.');
        }

        if (!in_array($action, ['create', 'update'], true)) {
            throw new RuntimeException('Aksi tidak dikenali.');
        }

        $id = $action === 'update' ? filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) : null;
        $nis = trim((string) ($_POST['nis'] ?? ''));
        $nama = trim((string) ($_POST['nama'] ?? ''));
        $jenisKelamin = (string) ($_POST['jenis_kelamin'] ?? '');
        $telp = trim((string) ($_POST['telp'] ?? ''));
        $alamat = trim((string) ($_POST['alamat'] ?? ''));

        if ($action === 'update' && !$id) {
            throw new RuntimeException('Data siswa tidak valid.');
        }
        if ($nis === '' || strlen($nis) > 11 || $nama === '' || strlen($nama) > 50 ||
            !in_array($jenisKelamin, ['Laki-laki', 'Perempuan'], true) ||
            $telp === '' || strlen($telp) > 15 || $alamat === '') {
            throw new RuntimeException('Lengkapi semua data. NIS maksimal 11 karakter, nama 50 karakter, dan telepon 15 karakter.');
        }

        $oldPhoto = null;
        if ($action === 'update') {
            $statement = $koneksi->prepare('SELECT foto FROM siswa WHERE id = ?');
            $statement->bind_param('i', $id);
            $statement->execute();
            $existing = $statement->get_result()->fetch_assoc();
            if (!$existing) {
                throw new RuntimeException('Data siswa tidak ditemukan.');
            }
            $oldPhoto = $existing['foto'];
        }

        $newPhoto = savePhoto($_FILES['foto'] ?? []);
        $foto = $newPhoto ?? $oldPhoto;
        if (!$foto) {
            throw new RuntimeException('Pas foto wajib dipilih.');
        }

        if ($action === 'create') {
            $statement = $koneksi->prepare('INSERT INTO siswa (nis, nama, jenis_kelamin, telp, alamat, foto) VALUES (?, ?, ?, ?, ?, ?)');
            $statement->bind_param('ssssss', $nis, $nama, $jenisKelamin, $telp, $alamat, $foto);
        } else {
            $statement = $koneksi->prepare('UPDATE siswa SET nis = ?, nama = ?, jenis_kelamin = ?, telp = ?, alamat = ?, foto = ? WHERE id = ?');
            $statement->bind_param('ssssssi', $nis, $nama, $jenisKelamin, $telp, $alamat, $foto, $id);
        }
        $statement->execute();
        if ($newPhoto && $oldPhoto) {
            removePhoto($oldPhoto);
        }
        redirectWithMessage($action === 'create' ? 'Data siswa berhasil ditambahkan.' : 'Data siswa berhasil diperbarui.');
    } catch (mysqli_sql_exception $exception) {
        if (isset($newPhoto)) {
            removePhoto($newPhoto);
        }
        $errorMessage = $exception->getCode() === 1062
            ? 'NIS tersebut sudah terdaftar. Gunakan NIS yang berbeda.'
            : 'Data belum dapat disimpan. Periksa kembali koneksi dan struktur database.';
    } catch (RuntimeException $exception) {
        if (isset($newPhoto)) {
            removePhoto($newPhoto);
        }
        $errorMessage = $exception->getMessage();
    }
}

$editing = null;
if (isset($_GET['edit'])) {
    $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
    if ($editId) {
        $statement = $koneksi->prepare('SELECT * FROM siswa WHERE id = ?');
        $statement->bind_param('i', $editId);
        $statement->execute();
        $editing = $statement->get_result()->fetch_assoc() ?: null;
    }
}

$result = $koneksi->query('SELECT id, nis, nama, jenis_kelamin, telp, alamat, foto FROM siswa ORDER BY id DESC');
$students = $result->fetch_all(MYSQLI_ASSOC);
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$formValues = $editing ?? ['nis' => '', 'nama' => '', 'jenis_kelamin' => '', 'telp' => '', 'alamat' => '', 'foto' => ''];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data Siswa — Ruang Kelas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main class="page-shell">
    <header class="topbar">
        <a class="brand" href="index.php" aria-label="Ruang Kelas, beranda"><span class="brand-mark">rk</span><span>ruang<span class="brand-light">kelas</span></span></a>
        <div class="topbar-note"><span class="status-dot"></span> Panel administrasi</div>
    </header>

    <section class="welcome-row">
        <div>
            <p class="eyebrow">DATA AKADEMIK <span>·</span> SISWA</p>
            <h1>Data siswa</h1>
            <p class="intro">Kelola informasi siswa dan pas foto dalam satu tempat.</p>
        </div>
        <div class="student-count"><span class="count-icon">▤</span><span><strong><?= count($students) ?></strong><small>siswa terdaftar</small></span></div>
    </section>

    <?php if ($flash): ?><div class="alert alert-<?= escape($flash['type']) ?>"><?= escape($flash['message']) ?></div><?php endif; ?>
    <?php if ($errorMessage !== ''): ?><div class="alert alert-error"><?= escape($errorMessage) ?></div><?php endif; ?>

    <div class="content-grid">
        <section class="card form-card" id="form-siswa">
            <div class="card-heading">
                <div><span class="section-kicker"><?= $editing ? 'PERBARUI INFORMASI' : 'FORMULIR SISWA' ?></span><h2><?= $editing ? 'Ubah data siswa' : 'Tambah siswa' ?></h2></div>
                <span class="heading-icon">＋</span>
            </div>
            <form method="post" enctype="multipart/form-data" class="student-form">
                <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
                <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>

                <label class="field"><span>NIS <b>*</b></span><input type="text" name="nis" maxlength="11" value="<?= escape($formValues['nis']) ?>" placeholder="Contoh: 240102001" required></label>
                <label class="field"><span>Nama lengkap <b>*</b></span><input type="text" name="nama" maxlength="50" value="<?= escape($formValues['nama']) ?>" placeholder="Masukkan nama siswa" required></label>
                <fieldset class="field gender-field"><legend>Jenis kelamin <b>*</b></legend><label class="radio-option"><input type="radio" name="jenis_kelamin" value="Laki-laki" <?= $formValues['jenis_kelamin'] === 'Laki-laki' ? 'checked' : '' ?> required><span class="radio-mark"></span>Laki-laki</label><label class="radio-option"><input type="radio" name="jenis_kelamin" value="Perempuan" <?= $formValues['jenis_kelamin'] === 'Perempuan' ? 'checked' : '' ?>><span class="radio-mark"></span>Perempuan</label></fieldset>
                <label class="field"><span>Nomor telepon <b>*</b></span><input type="tel" name="telp" maxlength="15" value="<?= escape($formValues['telp']) ?>" placeholder="08xxxxxxxxxx" required></label>
                <label class="field"><span>Alamat <b>*</b></span><textarea name="alamat" rows="3" placeholder="Alamat tempat tinggal" required><?= escape($formValues['alamat']) ?></textarea></label>

                <div class="field photo-field"><span>Pas foto <b>*</b></span>
                    <label class="upload-box" for="foto">
                        <div class="upload-preview" id="photoPreview"><?php if ($editing && $formValues['foto']): ?><img src="images/<?= rawurlencode($formValues['foto']) ?>" alt="Foto siswa saat ini"><?php else: ?><span class="upload-symbol">↑</span><?php endif; ?></div>
                        <span class="upload-copy"><strong id="uploadTitle"><?= $editing ? 'Ganti pas foto' : 'Pilih foto untuk diunggah' ?></strong><small id="uploadHint">JPG, PNG, atau WEBP · Maks. 3 MB</small></span>
                        <span class="browse-button">Pilih file</span>
                    </label>
                    <input class="file-input" id="foto" type="file" name="foto" accept="image/jpeg,image/png,image/webp" <?= $editing ? '' : 'required' ?>>
                </div>
                <div class="form-actions">
                    <?php if ($editing): ?><a class="button button-quiet" href="index.php">Batal</a><?php endif; ?>
                    <button class="button button-primary" type="submit"><?= $editing ? 'Simpan perubahan' : 'Simpan data siswa' ?><span>→</span></button>
                </div>
            </form>
        </section>

        <section class="card list-card">
            <div class="card-heading list-heading"><div><span class="section-kicker">DIREKTORI</span><h2>Daftar siswa</h2></div><span class="total-pill"><?= count($students) ?> siswa</span></div>
            <?php if (!$students): ?>
                <div class="empty-state"><div class="empty-icon">▤</div><h3>Belum ada siswa</h3><p>Data siswa yang disimpan akan muncul di sini.</p></div>
            <?php else: ?>
                <div class="table-wrap"><table><thead><tr><th>SISWA</th><th>NIS</th><th>JENIS KELAMIN</th><th>TELEPON</th><th>ALAMAT</th><th></th></tr></thead><tbody>
                <?php foreach ($students as $student): ?><tr>
                    <td><div class="student-cell"><img class="student-avatar" src="images/<?= rawurlencode($student['foto']) ?>" alt="Foto <?= escape($student['nama']) ?>"><span><strong><?= escape($student['nama']) ?></strong><small><?= escape($student['nis']) ?></small></span></div></td>
                    <td class="muted-cell"><?= escape($student['nis']) ?></td><td><span class="gender-tag"><?= escape($student['jenis_kelamin']) ?></span></td>
                    <td class="muted-cell"><?= escape($student['telp']) ?></td><td class="address-cell"><?= escape($student['alamat']) ?></td>
                    <td><div class="row-actions"><a class="edit-link" href="?edit=<?= (int) $student['id'] ?>#form-siswa" aria-label="Ubah <?= escape($student['nama']) ?>">Ubah</a><form method="post" class="delete-form" onsubmit="return confirm('Hapus data <?= escape($student['nama']) ?>?')"><input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $student['id'] ?>"><button class="delete-link" type="submit">Hapus</button></form></div></td>
                </tr><?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
            <div class="list-footnote"><span class="footnote-dot"></span>Data tersimpan di database sekolah</div>
        </section>
    </div>
    <footer class="footer"><span>ruangkelas <span class="footer-separator">/</span> Administrasi siswa</span><span>Data sekolah, lebih tertata.</span></footer>
</main>
<script>
const photoInput = document.getElementById('foto');
photoInput.addEventListener('change', () => {
    const file = photoInput.files[0];
    if (!file) return;
    document.getElementById('uploadTitle').textContent = file.name;
    document.getElementById('uploadHint').textContent = `${(file.size / 1024 / 1024).toFixed(2)} MB · Pratinjau foto`;
    const preview = document.getElementById('photoPreview');
    const image = document.createElement('img');
    image.alt = 'Pratinjau pas foto';
    image.src = URL.createObjectURL(file);
    preview.replaceChildren(image);
});
</script>
</body>
</html>
