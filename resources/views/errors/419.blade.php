@extends('errors.layout')
@section('code', '419')
@section('title', 'Sesi sudah habis')
@section('message', 'Halaman terlalu lama dibiarkan terbuka, jadi demi keamanan formulirnya tidak dikirim. Muat ulang halaman lalu coba lagi.')
@section('actions')
    <a href="javascript:history.back()" class="btn btn-ghost btn-block">Kembali &amp; Coba Lagi</a>
@endsection
