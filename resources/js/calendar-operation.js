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
  const userId = el.dataset.userId || ''
  const operationMode = el.dataset.operationMode === 'true'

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
    editable: !operationMode,
    selectable: !operationMode,
    eventAllow: (_dropInfo, ev) => !Boolean(ev.extendedProps?.hasRRule) && !operationMode,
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
          showServiceDetails(info.event.extendedProps)
        })
      }
    },

    eventClick: (info) => {
      const id = info.event.id
      if (!id) return
      info.jsEvent?.preventDefault()

      if (longPressRecent.has(String(id))) return

      showServiceDetails({
        id: id,
        title: info.event.title,
        status: info.event.extendedProps?.status,
        hasRRule: info.event.extendedProps?.hasRRule,
        location: info.event.extendedProps?.location,
        description: info.event.extendedProps?.description,
      })
    },

    select: operationMode ? null : (info) => {
    },

    dateClick: operationMode ? null : (info) => {
    },

    eventDrop: operationMode ? null : async (info) => {
      const id = info.event.id
      if (!id || !info.event.startStr) return
      const r = await fetch(`${updateBase}/${id}`, {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify({ scheduled_at: info.event.startStr }),
        credentials: 'same-origin',
      })
      if (!r.ok) console.error('Error actualizando evento:', r.status, await r.text())
    },

    businessHours: { daysOfWeek: [1, 2, 3, 4, 5], startTime: '08:00', endTime: '18:00' },

    events: async (fetchInfo, success, failure) => {
      try {
        const params = new URLSearchParams({
          start: fetchInfo.startStr,
          end: fetchInfo.endStr,
        })
        if (userId) {
          params.append('user_id', userId)
        }
        const url = `${eventsUrl}?${params.toString()}`
        const r = await fetch(url, { credentials: 'same-origin' })
        const events = await r.json()
        
        if (operationMode) {
          events.forEach(event => {
          })
        }
        
        success(events)
      } catch (e) {
        failure(e)
      }
    },
  })

  calendar.render()
  
  function showServiceDetails(props) {
    const canSeeLocation = el.dataset.canSeeLocation === 'true'
    const canSeeDescription = el.dataset.canSeeDescription === 'true'
    
    const isDark = document.documentElement.classList.contains('dark')
    
    const modal = document.createElement('div')
    modal.style.cssText = `
      position: fixed;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: rgba(0,0,0,0.5);
      display: flex;
      align-items: center;
      justify-content: center;
      z-index: 9999;
    `
    
    const content = document.createElement('div')
    const bgColor = isDark ? '#1f2937' : '#ffffff'
    const textColor = isDark ? '#f9fafb' : '#111827'
    const borderColor = isDark ? '#4b5563' : '#e5e7eb'
    
    content.style.cssText = `
      background: ${bgColor};
      color: ${textColor};
      padding: 24px;
      border-radius: 8px;
      border: 1px solid ${borderColor};
      max-width: 500px;
      width: 90%;
      max-height: 80vh;
      overflow-y: auto;
      box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
    `
    
    let html = `
      <h2 style="margin-top: 0; margin-bottom: 16px; color: ${textColor};">Detalles del Servicio</h2>
      <div style="margin-bottom: 12px; color: ${textColor};"><strong>Título:</strong> ${props.title || 'N/A'}</div>
    `
    
    if (canSeeLocation) {
      html += `<div style="margin-bottom: 12px; color: ${textColor};"><strong>Dirección:</strong> ${props.location || 'N/A'}</div>`
    }
    
    if (canSeeDescription) {
      html += `
        <div style="margin-bottom: 12px; color: ${textColor};"><strong>Notas:</strong></div>
        <div style="margin-bottom: 16px; white-space: pre-wrap; color: ${textColor};">${props.description || 'Sin notas'}</div>
      `
    }
    
    const buttonBg = isDark ? '#3b82f6' : '#2563eb'
    const buttonHoverBg = isDark ? '#2563eb' : '#1d4ed8'
    
    html += `<button id="close-modal" style="padding: 8px 16px; background: ${buttonBg}; color: white; border: none; border-radius: 4px; cursor: pointer; transition: background 0.2s;" onmouseover="this.style.background='${buttonHoverBg}'" onmouseout="this.style.background='${buttonBg}'">Cerrar</button>`
    
    content.innerHTML = html
    
    modal.appendChild(content)
    document.body.appendChild(modal)
    
    const closeBtn = modal.querySelector('#close-modal')
    closeBtn.addEventListener('click', () => {
      document.body.removeChild(modal)
    })
    
    modal.addEventListener('click', (e) => {
      if (e.target === modal) {
        document.body.removeChild(modal)
      }
    })
  }
  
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
  
  applyDarkModeStyles()
  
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
