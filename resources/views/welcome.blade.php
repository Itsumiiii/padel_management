<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => 'Beranda'])
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <div class="mx-auto flex min-h-screen max-w-6xl flex-col px-4 py-6 sm:px-6 lg:px-8">
            <header class="flex items-center justify-between gap-4 border-b border-zinc-200 pb-4 dark:border-zinc-800">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5 font-semibold tracking-tight">
                    <span class="flex size-9 items-center justify-center rounded-lg bg-zinc-900 text-white dark:bg-white dark:text-zinc-900">
                        <x-app-logo-icon class="size-5 fill-current" />
                    </span>
                    <span>{{ config('app.name', 'Padel Management') }}</span>
                </a>

                @if (Route::has('login'))
                    <nav class="flex items-center gap-2 sm:gap-3">
                        @auth
                            <flux:button :href="route('dashboard')" variant="primary" size="sm" wire:navigate>
                                Beranda
                            </flux:button>
                        @else
                            <flux:button :href="route('login')" variant="ghost" size="sm" wire:navigate>
                                Masuk
                            </flux:button>
                            @if (Route::has('register'))
                                <flux:button :href="route('register')" variant="primary" size="sm" wire:navigate>
                                    Daftar
                                </flux:button>
                            @endif
                        @endauth
                    </nav>
                @endif
            </header>

            <main class="flex flex-1 flex-col justify-center py-10 sm:py-16">
                <div class="grid items-center gap-8 lg:grid-cols-12">
                    <div class="space-y-5 lg:col-span-7">
                        <flux:badge color="green" size="sm">Sistem Pemesanan Lapangan Padel</flux:badge>
                        <h1 class="text-3xl font-bold tracking-tight text-zinc-900 sm:text-4xl lg:text-5xl dark:text-white">
                            Pesan Lapangan Padel Lebih Cepat, Rapi, dan Bebas Jadwal Bentrok
                        </h1>
                        <p class="max-w-2xl text-base leading-relaxed text-zinc-600 dark:text-zinc-300">
                            Pantau ketersediaan jam lapangan secara langsung, ajukan pemesanan sesuai waktu pilihan Anda,
                            dan kelola riwayat pemesanan dengan mudah dari komputer maupun ponsel.
                        </p>

                        <div class="flex flex-col gap-3 pt-2 sm:flex-row">
                            @auth
                                <flux:button :href="route('schedule.index')" variant="primary" icon="calendar-days" wire:navigate>
                                    Lihat Jadwal & Pesan
                                </flux:button>
                                <flux:button :href="route('courts.index')" variant="outline" icon="building-office" wire:navigate>
                                    Daftar Lapangan
                                </flux:button>
                            @else
                                <flux:button :href="route('register')" variant="primary" icon="user-plus" wire:navigate>
                                    Daftar Sekarang
                                </flux:button>
                                <flux:button :href="route('login')" variant="outline" icon="arrow-right-end-on-rectangle" wire:navigate>
                                    Masuk Pelanggan / Admin
                                </flux:button>
                            @endauth
                        </div>
                    </div>

                    <div class="grid gap-4 lg:col-span-5">
                        <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
                            <div class="mb-2 flex items-center gap-2 font-semibold text-zinc-900 dark:text-white">
                                <flux:icon name="clock" class="size-5 text-emerald-600 dark:text-emerald-400" />
                                <span>Cek Jadwal Real-Time</span>
                            </div>
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                                Lihat jam operasional serta slot waktu yang sudah terisi maupun masih tersedia per lapangan dan tanggal.
                            </p>
                        </div>

                        <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
                            <div class="mb-2 flex items-center gap-2 font-semibold text-zinc-900 dark:text-white">
                                <flux:icon name="shield-check" class="size-5 text-blue-600 dark:text-blue-400" />
                                <span>Validasi Anti-Bentrok</span>
                            </div>
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                                Sistem otomatis menolak rentang jam yang bertabrakan dan mengamankan pemesanan dengan penguncian transaksi.
                            </p>
                        </div>

                        <div class="rounded-xl border border-zinc-200 bg-white p-5 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
                            <div class="mb-2 flex items-center gap-2 font-semibold text-zinc-900 dark:text-white">
                                <flux:icon name="clipboard-document-list" class="size-5 text-amber-600 dark:text-amber-400" />
                                <span>Riwayat & Status Transparan</span>
                            </div>
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                                Pantau status konfirmasi pemesanan atau ajukan pembatalan jadwal langsung dari riwayat Anda.
                            </p>
                        </div>
                    </div>
                </div>
            </main>

            <footer class="border-t border-zinc-200 pt-4 text-center text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                &copy; {{ date('Y') }} Aplikasi Pemesanan Lapangan Padel &mdash; CV Panata Numasagi Perwakilan Garut
            </footer>
        </div>

        @fluxScripts
    </body>
</html>
