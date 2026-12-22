<div class="siswa-profile-banner">
    <img class="avatar siswa-profile-avatar" src="<?= base_url($siswa->foto) ?>" width="68" height="68" alt="Foto <?= html_escape($siswa->nama) ?>">
    <div class="siswa-profile-info">
        <div class="siswa-profile-greeting">Portal Siswa</div>
        <h1 class="siswa-profile-name"><?= html_escape($siswa->nama) ?></h1>
        <div class="siswa-profile-pills">
            <span class="siswa-pill siswa-pill-nis">
                <i class="fas fa-id-badge"></i><?= html_escape($siswa->nis) ?>
            </span>
            <span class="siswa-pill siswa-pill-kelas">
                <i class="fas fa-users"></i><?= html_escape($siswa->nama_kelas) ?>
            </span>
        </div>
    </div>
</div>

<script>
    $(`.avatar`).each(function () {
        $(this).on("error", function () {
            var src = $(this).attr('src').replace('profiles', 'foto_siswa');
            $(this).attr("src", src);
            $(this).on("error", function () {
                $(this).attr("src", base_url + 'assets/img/siswa.png');
            });
        });
    });
</script>
