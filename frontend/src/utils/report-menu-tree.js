// Cây menu: group có thể chứa group hoặc report ở mọi cấp.
export const cloneTree = (tree) => (tree || []).map(item => item.type === 'group'
  ? { ...item, children: cloneTree(item.children || []) }
  : { ...item })

const atPath = (tree, path = []) => path.reduce((items, index) => items?.[index]?.children, tree)
const parentPath = (path) => path.slice(0, -1)
const itemAt = (tree, path) => atPath(tree, parentPath(path))?.[path.at(-1)]

export const placedReportIds = (tree) => new Set((tree || []).flatMap(item => item.type === 'group'
  ? [...placedReportIds(item.children || [])]
  : [item.report_id]))

const reportNode = report => ({ type: 'report', report_id: report.id, code: report.code, name: report.name, is_active: report.is_active })
const hasReport = (items, reportId, except = null) => (items || []).some(item => item !== except && item.type === 'report' && item.report_id === reportId)

// Xóa mọi bản sao của một báo cáo trong toàn bộ cây (giữ nguyên cấu trúc danh mục).
export const removeReportById = (tree, reportId) => (tree || []).reduce((acc, item) => {
  if (item.type === 'group') {
    acc.push({ ...item, children: removeReportById(item.children || [], reportId) })
  } else if (item.report_id !== reportId) {
    acc.push(item)
  }
  return acc
}, [])

const removeReportByIdExcept = (items, reportId, keepNode) => (items || []).reduce((acc, item) => {
  if (item.type === 'group') {
    acc.push({ ...item, children: removeReportByIdExcept(item.children || [], reportId, keepNode) })
  } else if (item.report_id !== reportId || item === keepNode) {
    acc.push(item)
  }
  return acc
}, [])

// R481: một báo cáo chỉ được nằm ở một danh mục trong cùng một phân hệ.
export const groupReportIds = (tree, groupPath = []) => new Set((atPath(tree, groupPath) || [])
  .filter(item => item.type === 'report')
  .map(item => item.report_id))

// Chèn báo cáo vào danh mục đích và tự gỡ bản cũ ở danh mục khác (chèn trước khi gỡ để giữ nguyên định danh đích).
export const insertReport = (tree, report, targetPath = []) => {
  const next = cloneTree(tree)
  const destination = atPath(next, targetPath)
  if (!destination || hasReport(destination, report.id)) return next
  const node = reportNode(report)
  destination.push(node)
  return removeReportByIdExcept(next, report.id, node)
}

// Thêm nhiều báo cáo vào danh mục đích, tự chuyển khỏi danh mục cũ nếu báo cáo đã được xếp trước đó.
export const addReports = (tree, reports, targetPath = []) => {
  const next = cloneTree(tree)
  const destination = atPath(next, targetPath)
  if (!destination) return next
  const keptNodes = []
  const idsToRemove = new Set()
  for (const report of reports || []) {
    if (!report?.id || hasReport(destination, report.id)) continue
    const node = reportNode(report)
    destination.push(node)
    keptNodes.push(node)
    idsToRemove.add(report.id)
  }
  if (!keptNodes.length) return next
  const keptSet = new Set(keptNodes)
  const strip = (items) => (items || []).reduce((acc, item) => {
    if (item.type === 'group') {
      acc.push({ ...item, children: strip(item.children || []) })
    } else if (!idsToRemove.has(item.report_id) || keptSet.has(item)) {
      acc.push(item)
    }
    return acc
  }, [])
  return strip(next)
}

export const insertReportBefore = (tree, report, targetPath) => {
  const next = cloneTree(tree)
  const siblings = atPath(next, parentPath(targetPath))
  if (!siblings?.[targetPath.at(-1)] || hasReport(siblings, report.id)) return next
  const node = reportNode(report)
  siblings.splice(targetPath.at(-1), 0, node)
  return removeReportByIdExcept(next, report.id, node)
}

const isInside = (path, ancestor) => ancestor.length <= path.length && ancestor.every((index, i) => path[i] === index)

// Kéo một mục đang có trong cây: chuyển vào cuối danh mục đích (không tạo bản sao).
export const moveNode = (tree, sourcePath, targetPath = []) => {
  const next = cloneTree(tree)
  const source = atPath(next, parentPath(sourcePath))
  const node = source?.[sourcePath.at(-1)]
  const destination = atPath(next, targetPath)
  if (!node || !destination || (node.type === 'group' && isInside(targetPath, sourcePath))) return cloneTree(tree)
  if (node.type === 'report' && hasReport(destination, node.report_id, node)) return cloneTree(tree)
  source.splice(source.indexOf(node), 1)
  destination.push(node)
  return next
}

// Kéo một mục đang có trong cây: đặt ngay trước mục đích (có thể khác danh mục).
export const moveNodeBefore = (tree, sourcePath, targetPath) => {
  const next = cloneTree(tree)
  const source = atPath(next, parentPath(sourcePath))
  const node = source?.[sourcePath.at(-1)]
  const siblings = atPath(next, parentPath(targetPath))
  const target = siblings?.[targetPath.at(-1)]
  if (!node || !target || node === target || (node.type === 'group' && isInside(targetPath, sourcePath))) return cloneTree(tree)
  if (node.type === 'report' && hasReport(siblings, node.report_id, node)) return cloneTree(tree)
  source.splice(source.indexOf(node), 1)
  siblings.splice(siblings.indexOf(target), 0, node)
  return next
}

// Danh sách đường dẫn danh mục đang chứa báo cáo (một báo cáo có thể ở nhiều nơi).
export const reportGroupPaths = (tree, reportId, parents = []) => (tree || []).flatMap(item => {
  if (item.type === 'report') return item.report_id === reportId ? [parents] : []
  return reportGroupPaths(item.children || [], reportId, [...parents, item.name])
})

export const addGroup = (tree, targetPath = [], name = 'Danh mục báo cáo mới') => {
  const next = cloneTree(tree)
  const destination = atPath(next, targetPath)
  if (!destination) return next
  destination.push({ type: 'group', name, children: [] })
  return next
}

export const renameGroup = (tree, path, name) => {
  const next = cloneTree(tree)
  const item = itemAt(next, path)
  if (item?.type === 'group') item.name = name
  return next
}

// Removing a group promotes its children to the removed group's parent.
export const removeNode = (tree, path) => {
  const next = cloneTree(tree)
  const siblings = atPath(next, parentPath(path))
  const index = path.at(-1)
  const [removed] = siblings?.splice(index, 1) || []
  if (removed?.type === 'group' && removed.children?.length) {
    // Báo cáo đã có sẵn ở cấp cha thì không đưa lên nữa để tránh trùng trong cùng danh mục
    const promoted = removed.children.filter(item => item.type !== 'report' || !hasReport(siblings, item.report_id))
    siblings.splice(index, 0, ...promoted)
  }
  return next
}

export const moveSibling = (tree, path, step) => {
  const next = cloneTree(tree)
  const siblings = atPath(next, parentPath(path))
  const index = path.at(-1)
  const target = index + step
  if (!siblings || target < 0 || target >= siblings.length) return next
  ;[siblings[index], siblings[target]] = [siblings[target], siblings[index]]
  return next
}

export const toPayload = (tree) => (tree || []).map(item => item.type === 'group'
  ? { type: 'group', name: String(item.name || '').trim(), children: toPayload(item.children || []) }
  : { type: 'report', report_id: item.report_id })

export const validateTree = (tree) => {
  const seenReports = new Set()
  const validate = (items) => {
    const names = new Set()
    for (const item of items || []) {
      if (item.type === 'group') {
        const name = String(item.name || '').trim()
        if (!name) return 'Tên danh mục báo cáo không được để trống.'
        const key = name.toLocaleLowerCase('vi')
        if (names.has(key)) return `Danh mục "${name}" bị trùng tên cùng cấp.`
        names.add(key)
        const error = validate(item.children || [])
        if (error) return error
      } else if (!item.report_id || seenReports.has(item.report_id)) {
        return item.report_id ? 'Một báo cáo chỉ được xếp một lần trong cùng một phân hệ.' : 'Mục báo cáo không hợp lệ.'
      } else {
        seenReports.add(item.report_id)
      }
    }
    return ''
  }
  return validate(tree)
}
