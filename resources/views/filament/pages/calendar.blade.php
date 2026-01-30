<x-filament::page>
<div class="mb-4">
    @if(auth()->user()?->can('calendar.filter_by_user'))
        <div class="max-w-xs">
            {{ $this->form }}
        </div>
    @endif
</div>

<div
  id="calendar"
  data-events-url="{{ route('calendar.events') }}"
  data-update-url="{{ url('/admin/calendar/event') }}"
  data-create-url="{{ \App\Filament\Resources\ServiceResource::getUrl('create') }}"
  data-edit-base="{{ \App\Filament\Resources\ServiceResource::getUrl('index') }}"
  data-user-id="{{ $this->data['user_id'] ?? auth()->id() }}"
  wire:ignore
></div>

<script>
document.addEventListener('livewire:init', () => {
    Livewire.on('user-filter-changed', (event) => {
        const calendarEl = document.getElementById('calendar');
        if (calendarEl && event.userId !== undefined) {
            calendarEl.dataset.userId = event.userId;
            // Disparar evento personalizado para recargar el calendario
            window.dispatchEvent(new CustomEvent('user-filter-changed', { 
                detail: { userId: event.userId } 
            }));
        }
    });
});
</script>




    {{-- CSS por CDN (evita el error de Vite con index.css) --}}

<script src="https://unpkg.com/fullcalendar@6.1.11/index.global.min.js"></script>
<script src="https://unpkg.com/@fullcalendar/daygrid@6.1.11/index.global.min.js"></script>
<script src="https://unpkg.com/@fullcalendar/timegrid@6.1.11/index.global.min.js"></script>
<script src="https://unpkg.com/@fullcalendar/interaction@6.1.11/index.global.min.js"></script>
<script src="https://unpkg.com/@fullcalendar/core@6.1.11/locales-all.global.min.js"></script>



    {{-- Tu JS bundlado con Vite --}}
    @vite('resources/js/calendar.js')

    <style>#calendar{background:#fff;padding:12px;border-radius:12px}</style>
    <style>
  #calendar {
    background: #fff;
    padding: 12px;
    border-radius: 12px;
  }
  
  /* Estilos para modo claro */
  #calendar .fc {
    --fc-page-bg-color: #ffffff;
    --fc-neutral-bg-color: #f8fafc;
    --fc-border-color: #e5e7eb;
    --fc-page-text-color: #111827;
    --fc-neutral-text-color: #374151;
    --fc-button-text-color: #111827;
    --fc-button-bg-color: #e5e7eb;
    --fc-button-hover-bg-color: #d1d5db;
    --fc-button-active-bg-color: #cbd5e1;
    --fc-today-bg-color: rgba(250, 204, 21, 0.15);
    --fc-event-bg-color: #3b82f6;
    --fc-event-border-color: #3b82f6;
    --fc-event-text-color: #ffffff;
  }
  #calendar .fc .fc-toolbar-title,
  #calendar .fc .fc-col-header-cell-cushion,
  #calendar .fc .fc-daygrid-day-number,
  #calendar .fc .fc-daygrid-day-top,
  #calendar .fc .fc-timegrid-slot-label-cushion,
  #calendar .fc .fc-list-event-title {
    color: #111827;
  }
  
  /* Estilos para modo dark */
  .dark #calendar {
    background: #1f2937;
  }
  
  .dark #calendar .fc {
    --fc-page-bg-color: #1f2937;
    --fc-neutral-bg-color: #374151;
    --fc-border-color: #4b5563;
    --fc-page-text-color: #f9fafb;
    --fc-neutral-text-color: #d1d5db;
    --fc-button-text-color: #f9fafb;
    --fc-button-bg-color: #374151;
    --fc-button-hover-bg-color: #4b5563;
    --fc-button-active-bg-color: #6b7280;
    --fc-today-bg-color: rgba(250, 204, 21, 0.2);
    --fc-event-bg-color: #60a5fa;
    --fc-event-border-color: #60a5fa;
    --fc-event-text-color: #ffffff;
  }
  
  .dark #calendar .fc .fc-toolbar-title,
  .dark #calendar .fc .fc-col-header-cell-cushion,
  .dark #calendar .fc .fc-daygrid-day-number,
  .dark #calendar .fc .fc-daygrid-day-top,
  .dark #calendar .fc .fc-timegrid-slot-label-cushion,
  .dark #calendar .fc .fc-list-event-title,
  .dark #calendar .fc .fc-daygrid-day.fc-day-today .fc-daygrid-day-number {
    color: #f9fafb;
  }
  
  /* Encabezado de columnas (Lun, Mar, Mié, etc.) */
  .dark #calendar .fc .fc-scrollgrid-section-header,
  .dark #calendar .fc .fc-scrollgrid-section-header table,
  .dark #calendar .fc .fc-scrollgrid-section-header th,
  .dark #calendar .fc .fc-col-header th,
  .dark #calendar .fc .fc-col-header th.fc-col-header-cell,
  .dark #calendar .fc .fc-col-header-cell,
  .dark #calendar .fc table.fc-col-header thead th,
  .dark #calendar .fc table.fc-col-header thead {
    background-color: #1f2937 !important;
    border-color: #4b5563 !important;
  }
  
  .dark #calendar .fc .fc-scrollgrid-sync-inner {
    background-color: #1f2937 !important;
  }
  
  .dark #calendar .fc .fc-col-header-cell-cushion,
  .dark #calendar .fc .fc-col-header th a,
  .dark #calendar .fc .fc-col-header-cell a,
  .dark #calendar .fc table.fc-col-header a,
  .dark #calendar .fc .fc-scrollgrid-sync-inner a {
    color: #f9fafb !important;
  }
  
  .dark #calendar .fc .fc-daygrid-day {
    background-color: #1f2937;
  }
  
  .dark #calendar .fc .fc-daygrid-day-frame {
    background-color: #1f2937;
  }
  
  .dark #calendar .fc .fc-daygrid-day.fc-day-today {
    background-color: rgba(250, 204, 21, 0.1);
  }
  
  .dark #calendar .fc .fc-button {
    color: #f9fafb;
    background-color: #374151;
    border-color: #4b5563;
  }
  
  .dark #calendar .fc .fc-button:hover {
    background-color: #4b5563;
    border-color: #6b7280;
  }
  
  .dark #calendar .fc .fc-button:active,
  .dark #calendar .fc .fc-button.fc-button-active {
    background-color: #6b7280;
  }
</style>

</x-filament::page>
