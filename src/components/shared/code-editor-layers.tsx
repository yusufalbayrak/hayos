import { useLayoutEffect, useMemo, useState, type RefObject } from 'react'
import { cn } from '@/lib/utils'
import { findMatches } from './code-editor-find'

export type MatchBox = { left: number; top: number; width: number; height: number; matchIndex: number }

export function MatchLayer({ preRef, code, query, caseSensitive, active, scrollGen }: { preRef: RefObject<HTMLPreElement | null>; code: string; query: string; caseSensitive: boolean; active: number; scrollGen: number }) {
  const matches = useMemo(() => findMatches(code, query, caseSensitive), [code, query, caseSensitive])
  const [boxes, setBoxes] = useState<MatchBox[]>([])
  const capped = matches.length > 500

  useLayoutEffect(() => {
    const pre = preRef.current
    if (!pre || matches.length === 0) {
      setBoxes([])
      return
    }
    const preRect = pre.getBoundingClientRect()
    const originLeft = preRect.left + pre.clientLeft
    const originTop = preRect.top + pre.clientTop
    const nodes: Array<{ node: Text; start: number }> = []
    const walker = document.createTreeWalker(pre, NodeFilter.SHOW_TEXT)
    let total = 0
    let current = walker.nextNode()
    while (current) {
      nodes.push({ node: current as Text, start: total })
      total += (current as Text).textContent?.length ?? 0
      current = walker.nextNode()
    }
    const nodeAt = (position: number): number => {
      let lo = 0
      let hi = nodes.length - 1
      let best = -1
      while (lo <= hi) {
        const mid = (lo + hi) >> 1
        if (nodes[mid].start <= position) {
          best = mid
          lo = mid + 1
        } else {
          hi = mid - 1
        }
      }
      return best
    }
    const next: MatchBox[] = []
    matches.forEach((match, matchIndex) => {
      if (capped && matchIndex !== active) return
      const startIdx = nodeAt(match.start)
      const endIdx = nodeAt(Math.max(match.start, match.end - 1))
      if (startIdx < 0 || endIdx < 0) return
      const range = document.createRange()
      range.setStart(nodes[startIdx].node, Math.min(match.start - nodes[startIdx].start, nodes[startIdx].node.textContent?.length ?? 0))
      range.setEnd(nodes[endIdx].node, Math.min(match.end - nodes[endIdx].start, nodes[endIdx].node.textContent?.length ?? 0))
      for (const r of range.getClientRects()) {
        if (r.width === 0 && r.height === 0) continue
        next.push({ left: r.left + pre.scrollLeft - originLeft, top: r.top + pre.scrollTop - originTop, width: r.width, height: r.height, matchIndex })
      }
    })
    setBoxes(next)
  }, [preRef, matches, active, capped, scrollGen, code])

  if (boxes.length === 0) return null
  return (
    <>
      {boxes.map((box, key) => {
        if (capped && box.matchIndex !== active) return null
        const isActive = box.matchIndex === active
        return (
          <span
            key={key}
            // eslint-disable-next-line no-restricted-syntax -- olculen eslesme kutusu geometrisi (dinamik px), tokenla ifade edilemez
            style={{ left: box.left, top: box.top, width: box.width, height: box.height }}
            className={cn('absolute pointer-events-none rounded-[2px]', isActive ? 'bg-amber-400/45 ring-1 ring-amber-500/60' : 'bg-amber-300/25')}
          />
        )
      })}
    </>
  )
}


export function MarkLayer({ preRef, code, ranges, tone, scrollGen }: { preRef: RefObject<HTMLPreElement | null>; code: string; ranges: Array<{ start: number; end: number }>; tone: 'emerald' | 'sky' | 'skySoft'; scrollGen: number }) {
  const [boxes, setBoxes] = useState<MatchBox[]>([])

  useLayoutEffect(() => {
    const pre = preRef.current
    if (!pre) {
      setBoxes([])
      return
    }
    const preRect = pre.getBoundingClientRect()
    const originLeft = preRect.left + pre.clientLeft
    const originTop = preRect.top + pre.clientTop
    const nodes: Array<{ node: Text; start: number }> = []
    const walker = document.createTreeWalker(pre, NodeFilter.SHOW_TEXT)
    let total = 0
    let current = walker.nextNode()
    while (current) {
      nodes.push({ node: current as Text, start: total })
      total += (current as Text).textContent?.length ?? 0
      current = walker.nextNode()
    }
    const nodeAt = (position: number): number => {
      let lo = 0
      let hi = nodes.length - 1
      let best = -1
      while (lo <= hi) {
        const mid = (lo + hi) >> 1
        if (nodes[mid].start <= position) {
          best = mid
          lo = mid + 1
        } else {
          hi = mid - 1
        }
      }
      return best
    }
    const next: MatchBox[] = []
    for (const { start, end } of ranges) {
      const s = Math.max(0, Math.min(start, total))
      const e = Math.max(s, Math.min(end, total))
      const startIdx = nodeAt(s)
      const endIdx = nodeAt(Math.max(s, e - 1))
      if (startIdx < 0 || endIdx < 0) continue
      const range = document.createRange()
      range.setStart(nodes[startIdx].node, Math.min(s - nodes[startIdx].start, nodes[startIdx].node.textContent?.length ?? 0))
      range.setEnd(nodes[endIdx].node, Math.min(e - nodes[endIdx].start, nodes[endIdx].node.textContent?.length ?? 0))
      for (const r of range.getClientRects()) {
        if (r.width === 0 && r.height === 0) continue
        next.push({ left: r.left + pre.scrollLeft - originLeft, top: r.top + pre.scrollTop - originTop, width: r.width, height: r.height, matchIndex: 0 })
      }
    }
    setBoxes(next)
  }, [preRef, code, ranges, scrollGen])

  if (boxes.length === 0) return null
  return (
    <>
      {boxes.map((box, key) => (
        <span
          key={key}
          // eslint-disable-next-line no-restricted-syntax -- olculen isaret kutusu geometrisi (dinamik px), tokenla ifade edilemez
          style={{ left: box.left, top: box.top, width: box.width, height: box.height }}
          className={cn('absolute pointer-events-none rounded-[2px]', tone === 'sky' ? 'bg-sky-400/25 ring-1 ring-sky-500/70' : tone === 'skySoft' ? 'bg-sky-400/15' : 'bg-emerald-400/40 ring-1 ring-emerald-500/60')}
        />
      ))}
    </>
  )
}

