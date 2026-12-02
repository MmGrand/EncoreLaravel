/// <reference types="node" />
import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { compileTemplate, parse } from '@vue/compiler-sfc'
import ts from 'typescript'
import { describe, expect, it } from 'vitest'

function sourceFiles(directory: string): string[] {
  return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const path = join(directory, entry.name)
    if (entry.isDirectory()) return sourceFiles(path)
    return /\.(vue|[jt]s)$/.test(entry.name) && !entry.name.endsWith('.test.ts') ? [path] : []
  })
}

function dialogCalls(code: string, file: string): string[] {
  const source = ts.createSourceFile(file, code, ts.ScriptTarget.Latest, true, ts.ScriptKind.TSX)
  const calls: string[] = []
  const forbidden = new Set(['alert', 'confirm', 'prompt'])
  function visit(node: ts.Node): void {
    if (ts.isCallExpression(node)) {
      const target = node.expression
      const name = ts.isIdentifier(target) ? target.text
        : ts.isPropertyAccessExpression(target) ? target.name.text
          : ts.isElementAccessExpression(target) && ts.isStringLiteral(target.argumentExpression) ? target.argumentExpression.text : ''
      if (forbidden.has(name)) calls.push(`${file}:${source.getLineAndCharacterOfPosition(node.getStart()).line + 1}: ${name}`)
    }
    ts.forEachChild(node, visit)
  }
  visit(source)
  return calls
}

describe('browser dialog guard', () => {
  it('detects direct and property calls without matching strings', () => {
    expect(dialogCalls(`confirm('x'); window.alert('x'); globalThis['prompt']('x'); const text = "confirm("`, 'sample.ts'))
      .toHaveLength(3)
  })

  it('does not use browser dialogs in application scripts or templates', () => {
    const violations = sourceFiles(join(process.cwd(), 'src')).flatMap((file) => {
      const code = readFileSync(file, 'utf8')
      if (!file.endsWith('.vue')) return dialogCalls(code, file)
      const { descriptor, errors } = parse(code, { filename: file })
      if (errors.length) throw new Error(`Не удалось разобрать ${file}: ${errors.join(', ')}`)
      const template = descriptor.template
        ? compileTemplate({ source: descriptor.template.content, filename: file, id: file }).code : ''
      return [
        ...dialogCalls(descriptor.script?.content ?? '', file),
        ...dialogCalls(descriptor.scriptSetup?.content ?? '', file),
        ...dialogCalls(template, file),
      ]
    })
    expect(violations).toEqual([])
  })
})
