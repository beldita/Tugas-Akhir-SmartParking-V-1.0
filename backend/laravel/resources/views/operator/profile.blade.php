@extends('layouts.operator')

@section('title', 'Profil Operator — Smart Parking IoT')
@section('page_title', 'Profil & Keamanan Akun')

@section('breadcrumb')
    <a href="{{ route('operator.dashboard') }}" class="font-medium text-[#5664d2] hover:underline">Dashboard</a>
    <span class="mx-1.5">/</span>
    <span>Profil</span>
@endsection

@section('content')
    <div class="space-y-5">
        @if (session('status'))
            <div class="rounded-xl border border-[#1cbb8c]/30 bg-[#1cbb8c]/10 px-4 py-3 text-sm font-medium text-[#0f7a5a]" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-[#ff3d60]/30 bg-[#ff3d60]/10 px-4 py-3 text-sm text-[#a61c36]" role="alert">
                <p class="font-semibold">Periksa kembali input Anda:</p>
                <ul class="mt-1 list-disc pl-5 text-xs space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            {{-- Update Profile --}}
            <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">Informasi Akun</h2>
                    <p class="text-xs text-[#74788d]">Perbarui nama tampilan dan alamat email login operator.</p>
                </div>

                <form method="POST" action="{{ route('operator.profile.update') }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Nama Operator</label>
                        <input type="text" name="name" value="{{ old('name', $user->name) }}" required
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs text-[#343a40] focus:border-[#5664d2] focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Email Login</label>
                        <input type="email" name="email" value="{{ old('email', $user->email) }}" required
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs text-[#343a40] focus:border-[#5664d2] focus:outline-none">
                    </div>

                    <button type="submit" class="rounded-lg bg-[#5664d2] px-5 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#4552bd]">
                        Simpan Profil
                    </button>
                </form>
            </section>

            {{-- Change Password --}}
            <section class="rounded-xl bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,0.05)]">
                <div class="mb-4 border-b border-[#eff2f7] pb-3">
                    <h2 class="text-[15px] font-bold text-[#343a40]">Ubah Kata Sandi</h2>
                    <p class="text-xs text-[#74788d]">Gunakan kata sandi kuat minimal 8 karakter.</p>
                </div>

                <form method="POST" action="{{ route('operator.profile.password') }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Kata Sandi Saat Ini</label>
                        <input type="password" name="current_password" required autocomplete="current-password"
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs text-[#343a40] focus:border-[#5664d2] focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Kata Sandi Baru</label>
                        <input type="password" name="password" required minlength="8" autocomplete="new-password"
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs text-[#343a40] focus:border-[#5664d2] focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#505d69]">Konfirmasi Kata Sandi Baru</label>
                        <input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"
                               class="mt-1 w-full rounded-lg border border-[#ced4da] bg-white px-3 py-2 text-xs text-[#343a40] focus:border-[#5664d2] focus:outline-none">
                    </div>

                    <button type="submit" class="rounded-lg bg-[#252b3b] px-5 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#343a40]">
                        Ganti Kata Sandi
                    </button>
                </form>
            </section>
        </div>
    </div>
@endsection
