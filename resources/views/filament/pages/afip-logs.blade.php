<x-filament::page>
    <div class="space-y-4">

        <div class="grid grid-cols-1 md:grid-cols-6 gap-3">
            {{-- Archivo --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Archivo</label>
                <select wire:model="file" class="block w-full rounded-lg border-gray-300 focus:border-primary-600 focus:ring-primary-600">
                    @foreach($this->logFiles() as $fname => $label)
                        <option value="{{ $fname }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Evento --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Evento</label>
                <select wire:model="event" class="block w-full rounded-lg border-gray-300 focus:border-primary-600 focus:ring-primary-600">
                    <option value="">— Todos —</option>
                    @foreach($this->eventsInFile() as $v => $label)
                        <option value="{{ $v }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Nivel --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Nivel</label>
                <select wire:model="level" class="block w-full rounded-lg border-gray-300 focus:border-primary-600 focus:ring-primary-600">
                    <option value="">— Todos —</option>
                    @foreach(['INFO','NOTICE','WARNING','ERROR','CRITICAL','ALERT','EMERGENCY'] as $lvl)
                        <option value="{{ $lvl }}">{{ $lvl }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Trace --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Trace</label>
                <input type="text" wire:model.debounce.500ms="trace" placeholder="trace UUID"
                    class="block w-full rounded-lg border-gray-300 focus:border-primary-600 focus:ring-primary-600" />
            </div>

            {{-- ID Factura --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Factura</label>
                <input type="number" wire:model.debounce.500ms="invoiceId" placeholder="ID factura"
                    class="block w-full rounded-lg border-gray-300 focus:border-primary-600 focus:ring-primary-600" />
            </div>

            {{-- Buscar --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Buscar</label>
                <input type="text" wire:model.debounce.500ms="search" placeholder="buscar…"
                    class="block w-full rounded-lg border-gray-300 focus:border-primary-600 focus:ring-primary-600" />
            </div>
        </div>

        <div class="flex items-center gap-3">
            <label class="text-sm text-gray-700">Líneas (últimas)</label>
            <input type="number" min="50" max="5000" step="50" wire:model="limit"
                class="w-28 rounded-lg border-gray-300 focus:border-primary-600 focus:ring-primary-600" />
            <button type="button" wire:click="$refresh"
                class="ml-auto inline-flex items-center px-3 py-2 rounded-lg bg-primary-600 text-white hover:bg-primary-700">
                Actualizar
            </button>
        </div>

        <div class="mt-2 overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="border-b">
                        <th class="text-left py-2 pr-3">Fecha</th>
                        <th class="text-left py-2 pr-3">Nivel</th>
                        <th class="text-left py-2 pr-3">Evento</th>
                        <th class="text-left py-2 pr-3">Factura</th>
                        <th class="text-left py-2 pr-3">Pto</th>
                        <th class="text-left py-2 pr-3">Tipo/NC</th>
                        <th class="text-left py-2">Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($this->entries() as $e)
                        <tr class="border-b align-top">
                            <td class="py-1 pr-3 whitespace-nowrap">{{ $e['date'] }}</td>
                            <td class="py-1 pr-3">{{ $e['level'] }}</td>
                            <td class="py-1 pr-3">{{ $e['message'] }}</td>
                            <td class="py-1 pr-3">{{ $e['invoice_id'] ?? '—' }}</td>
                            <td class="py-1 pr-3">{{ $e['pos'] ?? '—' }}</td>
                            <td class="py-1 pr-3">{{ $e['voucher'] ?? '—' }}</td>
                            <td class="py-1">
                                <div class="text-gray-900">{{ $e['summary'] }}</div>
                                <details class="mt-1">
                                    <summary class="cursor-pointer text-xs text-gray-500">ver JSON</summary>
                                    <pre class="text-xs bg-gray-50 rounded p-2 overflow-x-auto">{{ json_encode($e['raw'], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-4 text-gray-500">Sin resultados</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament::page>
