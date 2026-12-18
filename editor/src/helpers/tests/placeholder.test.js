import {
  decodeExpressionsFromEditor,
  encodeExpressionsForEditor,
  RemoveHTMLTagsInString,
  removePlaceholderBadges,
  wrapPlaceholdersInBadges,
} from 'helpers'

describe('wrapPlaceholdersInBadges', () => {
  it('should wrap a participant placeholder in a badge', () => {
    const result = wrapPlaceholdersInBadges('Dear {TOKEN:FIRSTNAME}')
    expect(result).toBe('Dear <badge>{TOKEN:FIRSTNAME}</badge>')
  })

  it('should wrap survey and previous answer placeholders in badges', () => {
    const result = wrapPlaceholdersInBadges('{SID} {EXPIRY} {Q00_SQ001.shown}')
    expect(result).toBe(
      '<badge>{SID}</badge> <badge>{EXPIRY}</badge> <badge>{Q00_SQ001.shown}</badge>'
    )
  })

  it('should leave text without placeholders untouched', () => {
    const result = wrapPlaceholdersInBadges('Apples')
    expect(result).toBe('Apples')
  })

  it('should not wrap a placeholder twice when called repeatedly', () => {
    const once = wrapPlaceholdersInBadges('Apples {TOKEN:FIRSTNAME}')
    const twice = wrapPlaceholdersInBadges(once)
    expect(twice).toBe(once)
  })

  it('should handle empty and missing input gracefully', () => {
    expect(wrapPlaceholdersInBadges('')).toBe('')
    expect(wrapPlaceholdersInBadges()).toBe('')
  })
})

describe('removePlaceholderBadges', () => {
  it('should unwrap a badge back to the raw placeholder', () => {
    const result = removePlaceholderBadges(
      'Dear <badge>{TOKEN:FIRSTNAME}</badge>'
    )
    expect(result).toBe('Dear {TOKEN:FIRSTNAME}')
  })

  it('should keep the original text when wrapping and unwrapping', () => {
    const value = 'Survey ID {SID}, expires {EXPIRY}.'
    expect(removePlaceholderBadges(wrapPlaceholdersInBadges(value))).toBe(value)
  })

  it('should handle empty and missing input gracefully', () => {
    expect(removePlaceholderBadges('')).toBe('')
    expect(removePlaceholderBadges()).toBe('')
  })
})

describe('encodeExpressionsForEditor', () => {
  it('should encode the operators of an expression only', () => {
    expect(
      encodeExpressionsForEditor(
        '<p>A &amp; B {if(Q1 > 5 && Q1<Q2, "a", "b")}</p>'
      )
    ).toBe('<p>A &amp; B {if(Q1 &gt; 5 &amp;&amp; Q1&lt;Q2, "a", "b")}</p>')
  })

  it('should keep HTML tags inside an expression', () => {
    expect(
      encodeExpressionsForEditor('<p>{Q1 <strong>+</strong> Q2}</p>')
    ).toBe('<p>{Q1 <strong>+</strong> Q2}</p>')
  })

  it('should keep HTML tags with attributes inside an expression', () => {
    expect(
      encodeExpressionsForEditor(
        '{Q1 <span style="color: red;">+</span> Q2<br />}'
      )
    ).toBe('{Q1 <span style="color: red;">+</span> Q2<br />}')
  })

  it('should keep HTML tags with unquoted and boolean attributes', () => {
    expect(
      encodeExpressionsForEditor('{Q1 <span style=color:red>+</span> Q2}')
    ).toBe('{Q1 <span style=color:red>+</span> Q2}')
    expect(encodeExpressionsForEditor('{Q1 <span hidden>+</span> Q2}')).toBe(
      '{Q1 <span hidden>+</span> Q2}'
    )
  })

  it.each(['role="note"', "xml:lang='en' hidden"])(
    'should preserve tags with the quoted attribute %s',
    (attributes) => {
      const expression = `{Q1 <span ${attributes}>+</span> Q2}`
      const encoded = encodeExpressionsForEditor(expression)

      expect(encoded).toBe(expression)
      expect(RemoveHTMLTagsInString(encoded)).toBe('{Q1 + Q2}')
    }
  )

  it('should let both tags of an expression be removed for the sidebar', () => {
    expect(
      RemoveHTMLTagsInString(
        encodeExpressionsForEditor('{Q1 <span style=color:red>+</span> Q2}')
      )
    ).toBe('{Q1 + Q2}')
  })

  it('should encode comparisons with a question code named like a tag', () => {
    expect(encodeExpressionsForEditor('{Q1 <b && Q2 > 3}')).toBe(
      '{Q1 &lt;b &amp;&amp; Q2 &gt; 3}'
    )
    expect(encodeExpressionsForEditor('{Q1 <b and Q2 > 3}')).toBe(
      '{Q1 &lt;b and Q2 &gt; 3}'
    )
  })

  it('should keep entities inside an expression', () => {
    expect(
      encodeExpressionsForEditor(
        '{if(Q1==1,"&Eacute;t&eacute;","&#233;&#xE9;")}'
      )
    ).toBe('{if(Q1==1,"&Eacute;t&eacute;","&#233;&#xE9;")}')
  })
})

describe('decodeExpressionsFromEditor', () => {
  it('should decode the operators of an expression only', () => {
    expect(
      decodeExpressionsFromEditor(
        '<p>A &amp; B {if(Q1 &gt; 5 &amp;&amp; Q1&lt;Q2, "a", "b")}</p>'
      )
    ).toBe('<p>A &amp; B {if(Q1 > 5 && Q1<Q2, "a", "b")}</p>')
  })
})
