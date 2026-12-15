{{--
    Cajita emergente con cada pasada por el molinete (abajo a la derecha).
    Va adentro del x-data de la pagina: lee la sede de la variable "sede" de la pagina ('' = todas).
--}}
<div x-data="popupIngresos(() => sede)" x-init="iniciar()" class="fixed bottom-3 right-3 z-[60] w-80 flex flex-col items-end gap-2 pointer-events-none">
    <template x-for="it in visibles" :key="it.id">
        <div @click="cerrar(it.id)" x-transition.opacity.duration.300ms
             class="pointer-events-auto w-full cursor-pointer bg-ripper-card border-2 rounded-2xl shadow-2xl shadow-black p-2.5 flex gap-3"
             :class="it.denegado ? 'border-red-600' : (it.dias !== null && it.dias <= 3 ? 'border-amber-500' : 'border-green-600')">
            <div class="w-16 h-20 rounded-xl bg-black overflow-hidden shrink-0 flex items-center justify-center text-2xl font-black text-neutral-600">
                <template x-if="it.foto"><img :src="it.foto" class="w-full h-full object-cover" alt=""></template>
                <template x-if="!it.foto"><span x-text="it.nombre.slice(0, 1)"></span></template>
            </div>
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-1.5">
                    <span class="text-[10px] font-black uppercase rounded px-1.5 py-0.5"
                          :class="it.denegado ? 'bg-red-600 text-white' : 'bg-green-600 text-white'"
                          x-text="it.denegado ? 'Denegado' : 'Ingresó'"></span>
                    <span class="text-[11px] text-neutral-500" x-text="it.hora + (sedeActual() ? '' : ' · ' + it.sede)"></span>
                </div>
                <div class="font-bold leading-tight truncate mt-0.5" x-text="it.nombre"></div>
                <div class="text-[11px] text-neutral-400 truncate" x-text="it.denegado ? (it.motivo || 'Sin motivo') : (it.actividad || '')"></div>
                <div class="text-[11px] truncate" :class="it.dias !== null && it.dias < 0 ? 'text-red-300' : (it.dias !== null && it.dias <= 3 ? 'text-amber-300' : 'text-neutral-400')"
                     x-text="textoVence(it)"></div>
            </div>
        </div>
    </template>

    <div class="pointer-events-auto flex items-center gap-1 bg-black/90 border border-ripper-line rounded-full px-1 py-1 text-[11px]">
        <button @click="alternar()" class="flex items-center gap-1.5 rounded-full px-2 py-0.5 hover:bg-ripper-card"
                :title="activo ? 'Ocultar avisos del molinete' : 'Mostrar avisos del molinete'">
            <span class="w-2 h-2 rounded-full" :class="activo ? 'bg-green-400' : 'bg-neutral-600'"></span>
            <span :class="activo ? 'text-neutral-300' : 'text-neutral-500'" x-text="activo ? 'Molinete' : 'Molinete (oculto)'"></span>
        </button>
        <a :href="'{{ route('panel.molinete') }}' + (sedeActual() ? '?sede=' + sedeActual() : '')" target="_blank"
           class="rounded-full px-2 py-0.5 text-ripper hover:bg-ripper-card" title="Abrir la pantalla del molinete en otra pestaña">Pantalla ↗</a>
    </div>
</div>

@once
@push('scripts')
<script>
function popupIngresos(leerSede) {
    const leer = k => { try { return localStorage.getItem(k); } catch (e) { return null; } };
    return {
        activo: leer('rg_popup_molinete') !== '0',
        visibles: [], ultimoId: null, sedeVista: undefined, timer: null,
        sedeActual() { return leerSede() || ''; },
        iniciar() { this.consultar(); },
        alternar() {
            this.activo = !this.activo;
            try { localStorage.setItem('rg_popup_molinete', this.activo ? '1' : '0'); } catch (e) {}
            if (!this.activo) this.visibles = [];
        },
        cerrar(id) { this.visibles = this.visibles.filter(x => x.id !== id); },
        async consultar() {
            clearTimeout(this.timer);
            try {
                const sede = this.sedeActual();
                if (sede !== this.sedeVista) { this.sedeVista = sede; this.ultimoId = null; this.visibles = []; }
                const p = new URLSearchParams();
                if (sede) p.set('sede', sede);
                if (this.ultimoId !== null) p.set('despues', this.ultimoId);
                const r = await fetch('{{ route('panel.ingresos') }}?' + p, { headers: { Accept: 'application/json' } });
                if (r.ok) {
                    const j = await r.json();
                    if (this.ultimoId !== null && this.activo && sede === this.sedeActual()) {
                        // solo pasadas recientes (si la PC estuvo sin internet no aparece todo el atraso)
                        const limite = new Date(j.ahora.replace(' ', 'T')).getTime() - 3 * 60000;
                        for (const it of j.ingresos) {
                            if (new Date(it.ingreso_at.replace(' ', 'T')).getTime() < limite) continue;
                            this.visibles.push(it);
                            setTimeout(() => this.cerrar(it.id), it.denegado ? 20000 : 12000);
                        }
                        this.visibles = this.visibles.slice(-3);
                    }
                    this.ultimoId = j.ultimo_id;
                }
            } catch (e) {}
            this.timer = setTimeout(() => this.consultar(), document.hidden ? 15000 : 4000);
        },
        textoVence(it) {
            const partes = [];
            if (it.dias !== null) partes.push(it.dias < 0 ? 'Vencido hace ' + (-it.dias) + ' d' : (it.dias === 0 ? 'Vence hoy' : 'Vence en ' + it.dias + ' d'));
            if (it.clases !== null) partes.push('quedan ' + it.clases + ' ingresos');
            return partes.join(' · ');
        },
    };
}
</script>
@endpush
@endonce
