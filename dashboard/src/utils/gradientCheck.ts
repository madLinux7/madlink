export function validateCssGradientString(value: string): boolean {
  const trimmed = value.trim()

  // 1. Must start with a valid gradient function
  const funcRe = new RegExp(
    `^(?:${GRADIENT_FUNCTIONS.map((f) => f.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')})\\s*\\(`,
    'i',
  )
  if (!funcRe.test(trimmed)) return false

  // 2. Balanced parentheses and ensure no trailing characters
  let balance = 0
  let hasOpened = false
  for (let i = 0; i < trimmed.length; i++) {
    const ch = trimmed[i]
    if (ch === '(') {
      balance++
      hasOpened = true
    }
    if (ch === ')') balance--
    if (balance < 0) return false

    // If the main function's parenthesis has closed, but we are not at the end of the string
    if (hasOpened && balance === 0 && i !== trimmed.length - 1) return false
  }
  if (balance !== 0) return false

  // 3. No empty color functions — rgb(), hsl(), etc.
  if (new RegExp(`\\b(?:${COLOR_FUNCS})\\s*\\(\\s*\\)`, 'i').test(trimmed)) return false

  // 4. No trailing orphan comma before closing paren
  if (/,\s*\)/.test(trimmed)) return false

  // 5. Reject dangerous patterns
  const DANGEROUS = ['url(', 'expression(', '<', '>', '{', '}', ';']
  for (const pattern of DANGEROUS) {
    if (trimmed.toLowerCase().includes(pattern)) return false
  }

  // 6. Only allow characters valid inside a CSS gradient function
  if (/[^a-zA-Z0-9#%(),./\s\-+@]/.test(trimmed)) return false

  // 7. Every comma-separated segment must contain a color
  //    (first segment may be a structural prefix like "from 0deg")
  const inner = trimmed.replace(/^[a-z-]+\s*\(/i, '').replace(/\)$/, '')
  if (!inner.trim()) return false
  const segments = splitArgs(inner)
  for (const [i, segment] of segments.entries()) {
    if (!segment) return false
    if (i > 0 && !segmentHasColor(segment)) return false

    // Bare digit before hex/function color (no unit) is invalid: "2 #fff"
    if (new RegExp(`\\b\\d+\\s*(?:#|\\b(?:${COLOR_FUNCS})\\s*\\()`, 'i').test(segment)) return false
  }

  // 8. After a color function's ), the next non-whitespace char must be
  //    a comma, a number, or end — catches missing commas
  if (/\)\s*[a-zA-Z#(]/.test(trimmed)) return false

  // 9. Every bare letter-word must be an allowed CSS keyword
  //    Strip hex values first to avoid false positives (ff from #ff0000)
  const allowed = bareWordSet()
  const noHex = trimmed.replace(
    /#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})\b/g,
    '',
  )
  const wordMatches = noHex.match(/([a-zA-Z][a-zA-Z0-9-]*)/g)
  if (wordMatches) {
    for (const word of wordMatches) {
      if (!allowed.has(word.toLowerCase())) return false
    }
  }
  return true
}

const GRADIENT_FUNCTIONS = [
  'linear-gradient',
  'radial-gradient',
  'conic-gradient',
  'repeating-linear-gradient',
  'repeating-radial-gradient',
  'repeating-conic-gradient',
]

const NAMED_COLORS = [
  'aliceblue',
  'antiquewhite',
  'aqua',
  'aquamarine',
  'azure',
  'beige',
  'bisque',
  'black',
  'blanchedalmond',
  'blue',
  'blueviolet',
  'brown',
  'burlywood',
  'cadetblue',
  'chartreuse',
  'chocolate',
  'coral',
  'cornflowerblue',
  'cornsilk',
  'crimson',
  'cyan',
  'darkblue',
  'darkcyan',
  'darkgoldenrod',
  'darkgray',
  'darkgreen',
  'darkgrey',
  'darkkhaki',
  'darkmagenta',
  'darkolivegreen',
  'darkorange',
  'darkorchid',
  'darkred',
  'darksalmon',
  'darkseagreen',
  'darkslateblue',
  'darkslategray',
  'darkslategrey',
  'darkturquoise',
  'darkviolet',
  'deeppink',
  'deepskyblue',
  'dimgray',
  'dimgrey',
  'dodgerblue',
  'firebrick',
  'floralwhite',
  'forestgreen',
  'fuchsia',
  'gainsboro',
  'ghostwhite',
  'gold',
  'goldenrod',
  'gray',
  'green',
  'greenyellow',
  'grey',
  'honeydew',
  'hotpink',
  'indianred',
  'indigo',
  'ivory',
  'khaki',
  'lavender',
  'lavenderblush',
  'lawngreen',
  'lemonchiffon',
  'lightblue',
  'lightcoral',
  'lightcyan',
  'lightgoldenrodyellow',
  'lightgray',
  'lightgreen',
  'lightgrey',
  'lightpink',
  'lightsalmon',
  'lightseagreen',
  'lightskyblue',
  'lightslategray',
  'lightslategrey',
  'lightsteelblue',
  'lightyellow',
  'lime',
  'limegreen',
  'linen',
  'magenta',
  'maroon',
  'mediumaquamarine',
  'mediumblue',
  'mediumorchid',
  'mediumpurple',
  'mediumseagreen',
  'mediumslateblue',
  'mediumspringgreen',
  'mediumturquoise',
  'mediumvioletred',
  'midnightblue',
  'mintcream',
  'mistyrose',
  'moccasin',
  'navajowhite',
  'navy',
  'oldlace',
  'olive',
  'olivedrab',
  'orange',
  'orangered',
  'orchid',
  'palegoldenrod',
  'palegreen',
  'paleturquoise',
  'palevioletred',
  'papayawhip',
  'peachpuff',
  'peru',
  'pink',
  'plum',
  'powderblue',
  'purple',
  'rebeccapurple',
  'red',
  'rosybrown',
  'royalblue',
  'saddlebrown',
  'salmon',
  'sandybrown',
  'seagreen',
  'seashell',
  'sienna',
  'silver',
  'skyblue',
  'slateblue',
  'slategray',
  'slategrey',
  'snow',
  'springgreen',
  'steelblue',
  'tan',
  'teal',
  'thistle',
  'tomato',
  'turquoise',
  'violet',
  'wheat',
  'white',
  'whitesmoke',
  'yellow',
  'yellowgreen',
]

function splitArgs(inner: string): string[] {
  const segments: string[] = []
  let depth = 0
  let current = ''

  for (const ch of inner) {
    if (ch === '(') {
      depth++
      current += ch
    } else if (ch === ')') {
      depth--
      current += ch
    } else if (ch === ',' && depth === 0) {
      segments.push(current.trim())
      current = ''
    } else {
      current += ch
    }
  }

  const remaining = current.trim()
  if (remaining) segments.push(remaining)

  return segments
}

const COLOR_FUNCS = 'rgb|rgba|hsl|hsla|hwb|lab|lch|oklab|oklch|color'

function segmentHasColor(segment: string): boolean {
  if (/#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})\b/.test(segment))
    return true
  if (new RegExp(`\\b(?:${COLOR_FUNCS})\\s*\\(`, 'i').test(segment)) return true
  if (new RegExp(`\\b(?:${NAMED_COLORS.join('|')})\\b`, 'i').test(segment)) return true
  return false
}

const GRADIENT_KEYWORDS = [
  'to',
  'left',
  'right',
  'top',
  'bottom',
  'center',
  'at',
  'from',
  'in',
  'by',
  'circle',
  'ellipse',
  'closest-side',
  'farthest-side',
  'closest-corner',
  'farthest-corner',
  'srgb',
  'srgb-linear',
  'display-p3',
  'a98-rgb',
  'prophoto-rgb',
  'rec2020',
  'xyz',
  'xyz-d50',
  'xyz-d65',
  'longer',
  'shorter',
  'increasing',
  'decreasing',
  'specified',
  'hue',
  'deg',
  'turn',
  'rad',
  'grad',
  'px',
  'em',
  'rem',
  'vh',
  'vw',
  'vmin',
  'vmax',
  'oklab',
  'oklch',
  'hsl',
  'hwb',
  'lch',
  'lab',
  'none',
  'ch',
  'ex',
  'ic',
  'lh',
  'rlh',
  'vb',
  'vi',
  'svw',
  'svh',
  'dvw',
  'dvh',
  'lvw',
  'lvh',
  'svmin',
  'svmax',
  'dvmin',
  'dvmax',
  'lvmin',
  'lvmax',
  'pt',
  'pc',
  'in',
  'cm',
  'mm',
  'Q',
  'cqw',
  'cqh',
  'cqi',
  'cqb',
  'cqmin',
  'cqmax',
]

function bareWordSet(): Set<string> {
  const source = [
    ...NAMED_COLORS,
    ...GRADIENT_KEYWORDS,
    ...GRADIENT_FUNCTIONS,
    'rgb',
    'rgba',
    'hsl',
    'hsla',
    'hwb',
    'lab',
    'lch',
    'oklab',
    'oklch',
    'color',
    'linear',
    'radial',
    'conic',
    'gradient',
    'repeating',
  ] as string[]
  const set = new Set<string>()
  for (const w of source) set.add(w.toLowerCase())
  return set
}
