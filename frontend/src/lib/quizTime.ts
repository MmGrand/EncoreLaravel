export function formatAnswerTime(durationMs: number | null): string {
  if (durationMs === null) return '—'
  const tenths = Math.round(durationMs / 100)
  return `${(tenths / 10).toLocaleString('ru-RU', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} с`
}
