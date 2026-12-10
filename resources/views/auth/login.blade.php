@extends('layouts.app')
@section('titulo', 'Ingresar')
@section('contenido')
<div class="min-h-screen flex items-center justify-center px-4">
    <form method="POST" action="{{ url('/login') }}" class="w-full max-w-sm bg-ripper-card border border-ripper-line rounded-2xl p-8 space-y-5">
        @csrf
        <div class="text-center">
            <div class="text-3xl font-black tracking-tight"><span class="text-ripper">RIPPER</span> GYM</div>
            <div class="text-sm text-neutral-400 mt-1">Panel de administración</div>
        </div>
        @error('email')
            <div class="text-sm text-red-400 bg-red-950/40 border border-red-900 rounded-lg px-3 py-2">{{ $message }}</div>
        @enderror
        <div>
            <label class="text-sm text-neutral-400">Email</label>
            <input name="email" type="email" value="{{ old('email') }}" required autofocus
                   class="mt-1 w-full bg-black border border-ripper-line rounded-lg px-3 py-2 focus:outline-none focus:border-ripper">
        </div>
        <div>
            <label class="text-sm text-neutral-400">Contraseña</label>
            <input name="password" type="password" required
                   class="mt-1 w-full bg-black border border-ripper-line rounded-lg px-3 py-2 focus:outline-none focus:border-ripper">
        </div>
        <label class="flex items-center gap-2 text-sm text-neutral-400">
            <input type="checkbox" name="recordar" class="accent-yellow-400"> Recordarme
        </label>
        <button class="w-full bg-ripper text-black font-bold rounded-lg py-2.5 hover:brightness-110">Ingresar</button>
    </form>
</div>
@endsection
