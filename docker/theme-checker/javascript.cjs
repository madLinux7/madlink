'use strict'
const fs = require('node:fs')
const path = require('node:path')
const espree = require(require.resolve('espree', { paths: [path.dirname(fs.realpathSync(path.resolve(__dirname, '../../dashboard/node_modules/eslint')))] }))

const eslintScope = require(require.resolve('eslint-scope', { paths: [path.dirname(fs.realpathSync(path.resolve(__dirname, '../../dashboard/node_modules/eslint')))] }))
const forbidden = new Set(['fetch', 'XMLHttpRequest', 'navigator', 'document', 'globalThis', 'self', 'parent', 'top', 'opener', 'location', 'caches', 'indexedDB', 'Worker', 'SharedWorker', 'WebSocket', 'EventSource', 'BroadcastChannel', 'MessageChannel', 'postMessage', 'eval', 'Function','constructor', 'prototype', '__proto__', 'caller', 'callee', 'arguments', 'ownerDocument', 'defaultView', 'parentNode', 'parentElement', 'getRootNode', 'contentWindow', 'contentDocument', 'textContent', 'innerHTML', 'outerHTML', 'insertAdjacentHTML', 'src', 'srcset', 'href', 'action', 'formAction', 'cookie', 'localStorage', 'sessionStorage'])
const globals = new Set(['window', 'Math', 'Number', 'String', 'Boolean', 'Array', 'undefined', 'console'])
const globalProperties = {
  window: new Set(['scrollY', 'scrollX', 'innerWidth', 'innerHeight', 'addEventListener', 'removeEventListener']),
  Math: new Set(['min', 'max', 'abs', 'round', 'floor', 'ceil', 'PI']),
  Number: new Set(['isFinite', 'isInteger', 'parseFloat', 'parseInt']),
  String: new Set([]), Boolean: new Set([]), Array: new Set(['isArray']), Object: new Set(['keys', 'values', 'entries']), console: new Set(['warn', 'error']),
}
const allowedNodes = new Set(['Program','ExpressionStatement','ObjectExpression','Property','Identifier','Literal','FunctionExpression','FunctionDeclaration','ArrowFunctionExpression','BlockStatement','ReturnStatement','VariableDeclaration','VariableDeclarator','MemberExpression','CallExpression','ThisExpression','AssignmentExpression','BinaryExpression','LogicalExpression','UnaryExpression','ConditionalExpression','IfStatement','ArrayExpression','ChainExpression','EmptyStatement','ExportNamedDeclaration','ExportDefaultDeclaration','ForOfStatement','ForStatement','UpdateExpression','BreakStatement','ContinueStatement','TemplateLiteral','TemplateElement','ArrayPattern','AssignmentPattern','SpreadElement','RestElement'])
function children(node) {
  return Object.values(node).flatMap(value => Array.isArray(value) ? value : [value]).filter(value => value && typeof value === 'object' && typeof value.type === 'string')
}
function check(source, expression = false, alpineBindings = new Set()) {
  let ast
  try { ast = espree.parse(expression ? `(${source})` : source, { ecmaVersion: 'latest', sourceType: 'module', range: true }) }
  catch (error) { throw new Error(`Invalid presentation JavaScript: ${error.message}`) }
  const ownProperties = new Set()
  const topExpression = ast.body[0]?.expression
  if (expression && topExpression?.type === 'ObjectExpression') {
    for (const property of topExpression.properties) if (!property.computed && property.key?.type === 'Identifier') ownProperties.add(property.key.name)
  }
  const scope = eslintScope.analyze(ast, { ecmaVersion: 2024, sourceType: 'module', optimistic: false, ignoreEval: false })
  const resolved = new Set(scope.scopes.flatMap(scope => scope.references).filter(reference => reference.resolved).map(reference => reference.identifier))
  for (const reference of scope.globalScope.through) {
    const name = reference.identifier.name
    if (!globals.has(name) && !(expression && alpineBindings.has(name))) throw new Error(`Unknown JavaScript capability: ${name}`)
  }
  function walk(node, parent = null, key = null) {
    if (!allowedNodes.has(node.type)) throw new Error(`JavaScript syntax outside presentation allowlist: ${node.type}`)
    if (node.type === 'Identifier') {
      if (globals.has(node.name) && !['undefined'].includes(node.name) && !(parent?.type === 'MemberExpression' && key === 'object') && !(parent?.type === 'CallExpression' && key === 'callee' && ['Number','String','Boolean'].includes(node.name))) throw new Error(`Global capability cannot be passed as a value: ${node.name}`)
      if (forbidden.has(node.name)) throw new Error(`Forbidden JavaScript property: ${node.name}`)
      const property = (parent?.type === 'MemberExpression' && key === 'property' && !parent.computed) || (parent?.type === 'Property' && key === 'key' && !parent.computed)

    }
    if (node.type === 'MemberExpression') {
      const property = node.computed ? node.property.value : node.property.name
      if (node.computed && node.property.type !== 'Literal') throw new Error('Computed JavaScript capabilities are forbidden')
      const presentation = new Set(['scrollY','scrollX','innerWidth','innerHeight','min','max','abs','round','floor','ceil','PI','isFinite','isInteger','parseFloat','parseInt','isArray','keys','values','entries','warn','error','querySelector','querySelectorAll','add','remove','toggle','contains','addEventListener','removeEventListener','forEach','map','filter','find','some','every','includes','push','pop','join','slice','trim','length','style','opacity','transform','color','backgroundColor','classList','offsetTop','offsetHeight','offsetWidth','clientHeight','clientWidth','textContent','hidden','dataset','$nextTick','$refs','$root','aborted'])
      if (typeof property !== 'number' && !presentation.has(property) && !(node.object.type === 'ThisExpression' && ownProperties.has(property)) && !(node.object.type === 'MemberExpression' && node.object.property.name === '$refs')) throw new Error(`Unapproved presentation property: ${property}`)
      if (forbidden.has(property)) throw new Error(`Forbidden JavaScript property: ${property}`)
      if (node.object.type === 'Identifier' && globals.has(node.object.name) && !globalProperties[node.object.name]?.has(property)) throw new Error(`Forbidden global member: ${node.object.name}.${property}`)
    }
    if (node.type === 'Property' && (node.computed || forbidden.has(node.key.name ?? node.key.value) || node.kind !== 'init')) throw new Error('Dynamic, magic and accessor properties are forbidden')
    if (node.type === 'CallExpression') {
      if (node.callee.type === 'MemberExpression') {
        const name = node.callee.computed ? node.callee.property.value : node.callee.property.name
        const methods = new Set(['min','max','abs','round','floor','ceil','isFinite','isInteger','parseFloat','parseInt','isArray','keys','values','entries','warn','error','querySelector','querySelectorAll','add','remove','toggle','contains','addEventListener','removeEventListener','forEach','map','filter','find','some','every','includes','push','pop','join','slice','trim','$nextTick'])
        if (!methods.has(name) && !(node.callee.object.type === 'ThisExpression' && ownProperties.has(name))) throw new Error(`Unapproved presentation method: ${name}`)
        if (['addEventListener','removeEventListener'].includes(name) && !['scroll','resize','click','keydown','pointerenter','pointerleave'].includes(node.arguments[0]?.value)) throw new Error('Unapproved browser event')
        if (['querySelector','querySelectorAll'].includes(name) && node.callee.object.type === 'Identifier' && !['root'].includes(node.callee.object.name)) throw new Error('DOM queries must start at the supplied root')
      } else if (node.callee.type !== 'Identifier' || (!resolved.has(node.callee) && !(expression && alpineBindings.has(node.callee.name)) && !['Number','String','Boolean'].includes(node.callee.name))) throw new Error('Dynamic JavaScript execution is forbidden')
    }
    if (['AssignmentExpression','UpdateExpression'].includes(node.type)) {
      const target = node.left ?? node.argument
      if (target.type === 'MemberExpression') {
        const name = target.computed ? target.property.value : target.property.name
        if (!['opacity','transform','color','backgroundColor','hidden'].includes(name) && !(target.object.type === 'ThisExpression' && ownProperties.has(name))) throw new Error(`Unapproved DOM mutation: ${name}`)
      }
    }
    if (node.type === 'AssignmentExpression' && node.left.type === 'Identifier' && globals.has(node.left.name)) throw new Error('Global assignment is forbidden')
    for (const [childKey, value] of Object.entries(node)) {
      for (const child of Array.isArray(value) ? value : [value]) if (child && typeof child === 'object' && typeof child.type === 'string') walk(child, node, childKey)
    }
  }
  walk(ast)
}
if (require.main === module) {
  try {
    const report = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'))
    for (const item of report.javascript) {
      const bindings = new Set()
      for (const source of item.scopes ?? []) {
        const expression = espree.parse(`(${source})`, {ecmaVersion:'latest'}).body[0].expression
        if (expression.type !== 'ObjectExpression') throw new Error('Alpine data must be an inline checked object')
        for (const property of expression.properties) if (!property.computed && property.key?.type === 'Identifier') bindings.add(property.key.name)
      }
      check(item.source, item.expression, bindings)
    }
    process.stdout.write('JavaScript presentation AST checks passed.\n')
  } catch (error) { process.stderr.write(`${error.message}\n`); process.exitCode = 1 }
}
module.exports = { check }
