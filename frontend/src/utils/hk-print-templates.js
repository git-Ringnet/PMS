// Dòng 515 (note 01/12): mẫu in phiếu làm phòng (mẫu nhân viên) và FL/Supervisor Check List (mẫu Sup)
// dùng chung cho màn Phân công phòng và Room map (in nhanh, không cần phân công nhân viên).
import { compareRooms, deriveDisplayBookingStatus, getStatusSymbols } from './hk-room-status.js'

/**
 * Phòng trên Room map -> dòng in giống "danh sách phòng" của màn Phân công phòng
 * (tình trạng thực tế hiện tại, ký hiệu theo cấu hình buồng phòng, kèm back-to-back / EB).
 */
export function hkPrintRoomFromRoomMap(room, workDate, symbols) {
  const roomStatusCode = room.room_status_code || 'vacant_dirty'
  const liveRoom = {
    isBackToBack: !!room.is_back_to_back,
    extraBedQty: room.booking_status ? Number(room.extra_bed_qty || 0) : 0,
  }
  const bookingStatus = deriveDisplayBookingStatus(room, workDate)
  return {
    room_id: Number(room.id),
    room_number: room.room_number,
    room_type: room.room_class?.name || room.room_type || '',
    floor: room.floor,
    status: getStatusSymbols(symbols, roomStatusCode, bookingStatus, liveRoom).map(s => s.code).join(', '),
    isDirty: String(roomStatusCode).includes('dirty'),
  }
}

export function getEnglishShiftName(shift) {
  if (!shift) return 'WORK'
  const name = String(shift.name).trim().toLowerCase()
  if (name === '1' || name === 'sáng' || name === 'morning') return 'MORNING'
  if (name === '2' || name === 'chiều' || name === 'afternoon') return 'AFTERNOON'
  if (name === '0' || name === 'tối' || name === 'night') return 'NIGHT'
  return name.toUpperCase()
}

export function buildWorksheetLegend(symbols) {
  const hkItems = Object.entries(symbols?.hk || {}).map(([, v]) => `${v.code}: ${v.label}`)
  const bkItems = Object.entries(symbols?.booking || {}).filter(([, v]) => v.code).map(([, v]) => `${v.code}: ${v.label}`)
  return [...bkItems, ...hkItems]
}

export function legendGridHtml(legend) {
  return legend.map(l => {
    const parts = l.split(':')
    const code = parts[0]?.trim() || ''
    const label = parts[1]?.trim() || ''
    return `<div style="font-size:9px;line-height:1.4;color:#334155;">
      <strong style="color:#0f172a;display:inline-block;width:32px;">${code}</strong>: ${label}
    </div>`
  }).join('')
}

export const SUPERVISOR_PRINT_STYLE = `
    .sup-table { width:100%; border-collapse:collapse; font-size:10px; }
    .sup-table th, .sup-table td { border:1px solid #475569; padding:6px 8px; }
    .sup-table th { background:#f1f5f9; font-weight:700; text-transform:uppercase; font-size:9px; letter-spacing:0.5px; }
  `
export const WORKSHEET_PRINT_STYLE = '@media print{.page{page-break-after:always;}}'

/** Mở bản in ở tab mới (có thanh công cụ nút In). Trả về false khi trình duyệt chặn pop-up. */
export function openHkPrintPreview(title, bodyHtml, extraStyle = '', win = window.open('', '_blank')) {
  if (!win) return false
  win.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${title}</title>
    <style>
      body { margin:0; background:#e2e8f0; }
      .print-toolbar { position:sticky; top:0; z-index:10; display:flex; align-items:center; justify-content:space-between; gap:12px;
        padding:8px 16px; background:#1e293b; color:#fff; font:600 13px -apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; }
      .print-toolbar button { display:inline-flex; align-items:center; gap:6px; padding:6px 14px; border:none; border-radius:6px;
        background:#0ea5e9; color:#fff; font:600 13px inherit; cursor:pointer; }
      .print-toolbar button:hover { background:#0284c7; }
      .print-sheet { background:#fff; max-width:1100px; margin:12px auto; box-shadow:0 1px 4px rgba(15,23,42,.15); }
      @media print {
        .print-toolbar { display:none; }
        body { background:#fff; }
        .print-sheet { margin:0; max-width:none; box-shadow:none; }
      }
      ${extraStyle}
    </style></head>
    <body>
      <div class="print-toolbar">
        <span>${title}</span>
        <button type="button" onclick="window.print()" title="In">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
          In
        </button>
      </div>
      <div class="print-sheet">${bodyHtml}</div>
    </body></html>`)
  win.document.close()
  win.focus()
  return true
}

/** Phần dữ liệu của từng tờ phiếu làm phòng (người làm, tổng phòng, bảng phòng), dùng cho tờ có sẵn và mẫu thiết kế. */
export function worksheetParts({ sheets, cols }) {
  return sheets.map(sheet => {

    const sortedRooms = [...sheet.rooms].sort(compareRooms)

    const rows = sortedRooms.map((r, i) => {

      const roomNumColor = r.isDirty ? '#b91c1c' : '#0f172a'



      const cellHtml = cols.map(c => {

        if (c.is_fixed) {

          const lbl = String(c.label).toUpperCase()

          if (lbl === 'STT') {

            return `<td style="text-align:center;font-size:9px;border:1px solid #1e293b;padding:4px;color:#64748b;width:${c.width || 'auto'};">${i + 1}</td>`

          } else if (lbl === 'PHÒNG') {

            return `<td style="text-align:center;font-weight:800;font-size:12px;color:${roomNumColor};border:1px solid #1e293b;padding:4px;font-family:monospace;width:${c.width || 'auto'};">${r.room_number}</td>`

          } else if (lbl === 'LOẠI') {

            return `<td style="text-align:center;font-size:9px;border:1px solid #1e293b;padding:4px;color:#334155;width:${c.width || 'auto'};">${r.room_type || ''}</td>`

          } else if (lbl === 'TÌNH TRẠNG' || lbl === 'TRẠNG THÁI') {

            return `<td style="text-align:center;font-weight:700;font-size:9.5px;border:1px solid #1e293b;padding:4px;color:#0f172a;width:${c.width || 'auto'};">${r.status}</td>`

          }

        }

        return `<td style="border:1px solid #1e293b;padding:4px;width:${c.width || 'auto'};"></td>`

      }).join('')



      return `<tr style="height: 30px;">${cellHtml}</tr>`

    }).join('')



    const hasGroups = cols.some(c => c.parent_label)

    const row1Cells = []

    const row2Cells = []

    const processedIndices = new Set()



    for (let idx = 0; idx < cols.length; idx++) {

      if (processedIndices.has(idx)) continue

      const col = cols[idx]



      if (!hasGroups) {

        row1Cells.push(`<th style="font-size:8px;padding:6px 4px;text-align:center;border:1px solid #1e293b;font-weight:700;width:${col.width || 'auto'};">${col.label}</th>`)

        processedIndices.add(idx)

      } else {

        if (!col.parent_label) {

          row1Cells.push(`<th rowspan="2" style="font-size:8px;padding:6px 4px;text-align:center;border:1px solid #1e293b;font-weight:700;width:${col.width || 'auto'};">${col.label}</th>`)

          processedIndices.add(idx)

        } else {

          let count = 0

          let totalWidth = 0

          let hasWidth = false

          const groupCols = []



          for (let j = idx; j < cols.length; j++) {

            if (cols[j].parent_label === col.parent_label) {

              count++

              groupCols.push(cols[j])

              processedIndices.add(j)

              const wVal = parseInt(cols[j].width)

              if (!isNaN(wVal)) {

                totalWidth += wVal

                hasWidth = true

              }

            } else {

              break

            }

          }



          const groupWidthStr = hasWidth ? `width:${totalWidth}px;` : ''

          row1Cells.push(`<th colspan="${count}" style="font-size:8px;padding:4px 2px;text-align:center;border:1px solid #1e293b;font-weight:700;${groupWidthStr}">${col.parent_label}</th>`)



          groupCols.forEach(gc => {

            row2Cells.push(`<th style="font-size:7.5px;padding:4px 2px;text-align:center;border:1px solid #1e293b;font-weight:700;white-space:pre-line;word-break:break-all;width:${gc.width || 'auto'};">${gc.label}</th>`)

          })

        }

      }

    }



    const headerHtml = `

      <tr style="background:#f1f5f9;border-bottom:1px solid #1e293b;">

        ${row1Cells.join('')}

      </tr>

      ${hasGroups && row2Cells.length ? `<tr style="background:#f1f5f9;border-bottom:2px solid #1e293b;">${row2Cells.join('')}</tr>` : ''}

    `



    const staffHtml = sheet.staffNames

      ? `<strong style="font-size:12px;color:#0f172a;">${sheet.staffNames}</strong>`

      : `<span style="display:inline-block;width:220px;border-bottom:1px solid #475569;">&nbsp;</span>`



    return { staffHtml, totalRooms: sortedRooms.length, tableHtml: `<table style="width:100%;border-collapse:collapse;font-size:9px;border:1px solid #1e293b;">

        <thead>

          ${headerHtml}

        </thead>

        <tbody>${rows}</tbody>

      </table>` }

  })
}

/**
 * Mẫu nhân viên: ROOM ATTENDANT WORKSHEET, mỗi nhóm một trang.
 * sheets: [{ staffNames, rooms: [{ room_number, room_type, floor, status, isDirty }] }]
 */
export function worksheetPagesHtml({ sheets, cols, engShiftName, dateStr, legendHtml }) {
  return worksheetParts({ sheets, cols }).map(({ staffHtml, totalRooms, tableHtml }) => `<div class="page" style="padding:15mm 10mm;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">

      <div style="display:flex;justify-content:space-between;align-items:flex-end;border-bottom:2px solid #0f172a;padding-bottom:8px;margin-bottom:12px;">

        <div>

          <h2 style="font-size:15px;font-weight:800;margin:0;text-transform:uppercase;letter-spacing:0.5px;">ROOM ATTENDANT ${engShiftName} WORKSHEET</h2>

          <div style="font-size:9px;color:#475569;margin-top:2px;">PMS HOTEL HOUSEKEEPING SYSTEM</div>

        </div>

        <div style="text-align:right;font-size:10px;font-weight:500;">

          <div>DATE: <span style="font-weight:700;">${dateStr}</span></div>

          <div style="margin-top:2px;">SHIFT: <span style="font-weight:700;color:#0284c7;">${engShiftName}</span></div>

        </div>

      </div>



      <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:8px 12px;margin-bottom:12px;font-size:11px;display:flex;justify-content:space-between;align-items:center;">

        <div>HOUSEKEEPING ATTENDANT: ${staffHtml}</div>

        <div>TOTAL ROOMS: <strong style="font-size:12px;color:#0f172a;">${totalRooms}</strong></div>

      </div>



      ${tableHtml}



      <div style="margin-top:15px;border-top:1px dashed #cbd5e1;padding-top:10px;">

        <div style="font-size:9px;font-weight:700;color:#475569;margin-bottom:6px;text-transform:uppercase;letter-spacing:0.5px;">BẢNG GIẢI THÍCH KÝ HIỆU / STATUS LEGEND:</div>

        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:8px 12px;">

          ${legendHtml}

        </div>

      </div>

    </div>`)
}

/** Mẫu Sup: FL / SUPERVISOR CHECK LIST. rooms đã sắp xếp: [{ room_number, room_type, status, isDirty }] */
export function supervisorChecklistHtml({ rooms, cols, engShiftName, dateStr, legendHtml, printedAt = new Date().toLocaleString('vi-VN') }) {
  const rows = rooms.map(r => {

    const roomNumColor = r.isDirty ? '#b91c1c' : '#059669'



    // 3 cột đầu là dữ liệu, các cột còn lại để trống cho supervisor ghi

    const dataCells = [

      `<td style="text-align:center;color:${roomNumColor};font-weight:800;font-size:12px;font-family:monospace;border:1px solid #475569;padding:6px 8px;">${r.room_number}</td>`,

      `<td style="text-align:center;font-size:10px;border:1px solid #475569;padding:6px 8px;color:#334155;">${r.room_type}</td>`,

      `<td style="text-align:center;font-weight:700;font-size:10px;border:1px solid #475569;padding:6px 8px;color:#0f172a;">${r.status}</td>`,

      ...cols.slice(3).map((c, i) =>

        i === cols.slice(3).findIndex(x => x.label === 'Attendance')

          ? `<td style="text-align:center;border:1px solid #475569;padding:6px 8px;font-size:11px;color:#64748b;">☐</td>`

          : `<td style="border:1px solid #475569;padding:6px 8px;"></td>`

      )

    ].join('')

    return `<tr style="height:32px;">${dataCells}</tr>`

  }).join('')



  const body = `<div style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;padding:10mm;">

    <div style="display:flex;justify-content:space-between;align-items:flex-end;border-bottom:2px solid #0f172a;padding-bottom:8px;margin-bottom:15px;">

      <div>

        <h1 style="font-size:18px;font-weight:800;margin:0;text-transform:uppercase;letter-spacing:0.5px;">FL / SUPERVISOR CHECK LIST</h1>

        <div style="font-size:10px;color:#475569;margin-top:2px;">PMS HOTEL HOUSEKEEPING SYSTEM</div>

      </div>

      <div style="text-align:right;font-size:10px;font-weight:500;">

        <div>DATE: <span style="font-weight:700;">${dateStr}</span></div>

        <div style="margin-top:2px;">SHIFT: <span style="font-weight:700;color:#0284c7;">${engShiftName}</span></div>

      </div>

    </div>



    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:10px 15px;margin-bottom:15px;font-size:11px;display:grid;grid-template-columns:2fr 1fr 1fr;gap:20px;">

      <div>SUPERVISOR NAME: <span style="display:inline-block;width:140px;border-bottom:1px solid #475569;margin-left:4px;">&nbsp;</span></div>

      <div>BLOCK: <span style="display:inline-block;width:60px;border-bottom:1px solid #475569;margin-left:4px;">&nbsp;</span></div>

      <div style="text-align:right;">TOTAL ROOMS: <strong style="font-size:12px;color:#0f172a;">${rooms.length}</strong></div>

    </div>



    <table class="sup-table">

      <thead>

        <tr>

          ${cols.map(c => `<th style="text-align:center;${c.width ? 'width:' + c.width : ''}">${c.label}</th>`).join('')}

        </tr>

      </thead>

      <tbody>${rows}</tbody>

    </table>



    <div style="margin-top:20px;display:flex;justify-content:space-between;align-items:flex-start;gap:20px;">

      <div style="flex:1;border:1px solid #cbd5e1;border-radius:6px;padding:10px 15px;background:#f8fafc;">

        <div style="font-weight:700;font-size:11px;margin-bottom:8px;color:#0f172a;text-transform:uppercase;">Side Duties (Công việc phụ)</div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:10px;">

          ${['Pantry (Kho tủ)', 'Corridor (Hành lang)', 'Elevator (Thang máy)', 'Trolley (Xe đẩy)'].map(d => `

            <div style="display:flex;align-items:center;gap:6px;">

              <span>- ${d}:</span>

              <span style="font-weight:500;color:#475569;">Đạt ☐ / Chưa đạt ☐</span>

            </div>

          `).join('')}

        </div>

      </div>

      <div style="width:250px;text-align:right;margin-top:10px;">

        <div style="font-weight:700;font-size:11px;color:#0f172a;text-transform:uppercase;margin-bottom:40px;">SUPERVISOR SIGNATURE</div>

        <div style="border-top:1px solid #475569;display:inline-block;width:180px;"></div>

      </div>

    </div>



    <div style="margin-top:20px;border-top:1px dashed #cbd5e1;padding-top:10px;">

      <div style="font-size:9px;font-weight:700;color:#475569;margin-bottom:6px;text-transform:uppercase;letter-spacing:0.5px;">BẢNG GIẢI THÍCH KÝ HIỆU / STATUS LEGEND:</div>

      <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:8px 12px;">

        ${legendHtml}

      </div>

    </div>



    <div style="margin-top:15px;font-size:9px;color:#64748b;text-align:right;">Printed by: ${printedAt}</div>

  </div>`
  return body
}
