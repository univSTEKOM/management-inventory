@props(['user', 'teamPhoto' => null])
<section class="ha-welcome" aria-labelledby="welcome-heading">
    <div class="ha-welcome-copy">
        <h2 id="welcome-heading">Selamat Datang, {{ $user->name }}!</h2>
        <p>Panel inventaris siap digunakan. Pantau penyusutan aset, jalankan stock opname, dan kelola lokasi penyimpanan barang.</p>
        @if ($user->roles->isNotEmpty())
            <span class="ha-role">{{ $user->roles->pluck('name')->join(' · ') }}</span>
        @endif
    </div>
    <div class="ha-welcome-visual" aria-hidden="true">
        <div class="ha-welcome-artwork">
            <div class="ha-welcome-ring"></div>
            @if ($teamPhoto)
                <img src="{{ $teamPhoto }}" alt="" class="ha-team-photo" />
            @endif
        </div>
    </div>
</section>
