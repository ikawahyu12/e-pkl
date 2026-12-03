<?php
class BerandaController extends Controller
{
    public function __construct()
    {
        $this->requireLogin();
    }

    public function index()
    {
        $u = current_user();

        // TODO: ambil data asli dari model (anggota Beranda). Sekarang data dummy.
        $data = [
            'title'    => 'Beranda',
            'showBack' => false,
            'wide'     => true,
            'nama'     => $u['nama'],
            'instansi' => $u['instansi'],
        ];
        $this->render('siswa/beranda/index', $data);
    }
}
