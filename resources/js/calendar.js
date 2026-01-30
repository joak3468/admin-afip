import { Calendar } from '@fullcalendar/core'
import dayGridPlugin from '@fullcalendar/daygrid'
import timeGridPlugin from '@fullcalendar/timegrid'
import interactionPlugin from '@fullcalendar/interaction'
import rrulePlugin from '@fullcalendar/rrule'
import esLocale from '@fullcalendar/core/locales/es'

document.addEventListener('DOMContentLoaded', async () => {
  const el = document.getElementById('calendar')
  if (!el) return

  const eventsUrl  = el.dataset.eventsUrl
  const updateBase = el.dataset.updateUrl
  const createUrl  = el.dataset.createUrl
  const editBase   = el.dataset.editBase || '/admin/services'

  const LONG_PRESS_MS = 600
  const longPressRecent = new Set()

  function attachLongPress(el, eventId, onLongPress) {
    let timer = null
    let moved = false

    const start = (ev) => {
      moved = false
      if (ev.touches && ev.touches.length > 1) return
      timer = window.setTimeout(() => {
        longPressRecent.add(String(eventId))
        setTimeout(() => longPressRecent.delete(String(eventId)), 1200)
        try { onLongPress(ev) } catch (_) {}
      }, LONG_PRESS_MS)
    }

    const cancel = () => { if (timer) { clearTimeout(timer); timer = null } }
    const move   = () => { moved = true; cancel() }

    el.addEventListener('mousedown', start, { passive: true })
    el.addEventListener('touchstart', start, { passive: true })

    el.addEventListener('mouseup', cancel, { passive: true })
    el.addEventListener('mouseleave', cancel, { passive: true })
    el.addEventListener('touchend', cancel, { passive: true })
    el.addEventListener('touchcancel', cancel, { passive: true })
    el.addEventListener('touchmove', move, { passive: true })
  }

  const calendar = new Calendar(el, {
    locale: esLocale,
    timeZone: 'local',
    initialView: 'dayGridMonth',
    height: 'auto',
    headerToolbar: {
      left: 'prev,next today',
      center: 'title',
      right: 'dayGridMonth,timeGridWeek,timeGridDay',
    },
    plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin, rrulePlugin],
    editable: true,
    selectable: true,
    eventAllow: (_dropInfo, ev) => true,
    eventTimeFormat: {
      hour: '2-digit',
      minute: '2-digit',
      hour12: false,
    },
    slotLabelFormat: {
      hour: '2-digit',
      minute: '2-digit',
      hour12: false,
    },

    eventDidMount: (info) => {
      if (info.event.extendedProps?.hasRRule) {
        attachLongPress(info.el, info.event.id, () => {
          window.location.href = `${editBase}/${encodeURIComponent(info.event.id)}/edit`
        })
      }
    },

    eventClick: (info) => {
      const id = info.event.id
      if (!id) return
      info.jsEvent?.preventDefault()

      if (longPressRecent.has(String(id))) return

      if (info.event.extendedProps?.hasRRule) {
        const startIso = info.event.start
          ? info.event.start.toISOString()
          : (info.event.startStr || '')

        const params = new URLSearchParams({
          series_id: String(id),
          start: startIso,
        })
        window.location.href = `/admin/calendar/occurrence?${params.toString()}`
        return
      }

      window.location.href = `${editBase}/${encodeURIComponent(id)}/edit`
    },

    select: (info) => {
      const startIso = info.start.toISOString()
      window.location.href = `${createUrl}?scheduled_at=${encodeURIComponent(startIso)}`
    },

    dateClick: (info) => {
      const d = new Date(info.date)
      d.setHours(8, 0, 0, 0)
      const startIso = d.toISOString()
      window.location.href = `${createUrl}?scheduled_at=${encodeURIComponent(startIso)}`
    },

    eventDrop: async (info) => {
      const id = info.event.id
      if (!id || !info.event.startStr) return
      
      const payload = {
        scheduled_at: info.event.startStr
      }
      
      if (info.event.extendedProps?.hasRRule && info.oldEvent) {
        payload.original_scheduled_at = info.oldEvent.startStr || info.oldEvent.start?.toISOString()
      }
      
      const r = await fetch(`${updateBase}/${id}`, {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify(payload),
        credentials: 'same-origin',
      })
      
      if (!r.ok) {
        const errorText = await r.text()
        console.error('Error actualizando evento:', r.status, errorText)
        info.revert()
      } else {
        calendar.refetchEvents()
      }
    },

    businessHours: { daysOfWeek: [1, 2, 3, 4, 5], startTime: '08:00', endTime: '18:00' },

    events: async (fetchInfo, success, failure) => {
      try {
        const userId = el.dataset.userId || ''
        const params = new URLSearchParams({
          start: fetchInfo.startStr,
          end: fetchInfo.endStr,
        })
        if (userId) {
          params.append('user_id', userId)
        }
        const url = `${eventsUrl}?${params.toString()}`
        const r = await fetch(url, { credentials: 'same-origin' })
        success(await r.json())
      } catch (e) {
        failure(e)
      }
    },
  })

  calendar.render()
  
  window.addEventListener('user-filter-changed', (event) => {
    const newUserId = event.detail?.userId
    if (newUserId !== undefined) {
      el.dataset.userId = newUserId
      calendar.refetchEvents()
    }
  })
  
  // Aplicar estilos dark mode al encabezado de columnas
  function applyDarkModeStyles() {
    if (document.documentElement.classList.contains('dark')) {
      const headerCells = el.querySelectorAll('.fc-col-header th, .fc-col-header-cell')
      headerCells.forEach(cell => {
        cell.style.backgroundColor = '#1f2937'
        cell.style.borderColor = '#4b5563'
        cell.style.color = '#f9fafb'
      })
      
      const headerCushions = el.querySelectorAll('.fc-col-header-cell-cushion')
      headerCushions.forEach(cushion => {
        cushion.style.color = '#f9fafb'
      })
      
      const syncInners = el.querySelectorAll('.fc-scrollgrid-sync-inner')
      syncInners.forEach(inner => {
        inner.style.backgroundColor = '#1f2937'
      })
    }
  }
  
  // Aplicar estilos iniciales
  applyDarkModeStyles()
  
  // Observar cambios en el modo dark
  const observer = new MutationObserver(() => {
    applyDarkModeStyles()
  })
  
  observer.observe(document.documentElement, {
    attributes: true,
    attributeFilter: ['class']
  })
  
  calendar.on('eventsSet', applyDarkModeStyles)
  calendar.on('viewDidMount', applyDarkModeStyles)
})
