# Design Language

Applies to all UI work in this project: landing pages, app pages, components, and Ui primitives.

## No rules, boxes, or badges

- Never use horizontal rules (`<hr>`, `border-t`, `border-b`, `divide-y`) to separate sections. Separate with spacing (larger gaps between groups) and type hierarchy instead.
- Never use boxed borders (bordered cards, outlined panels) to contain content. Use an unboxed block with a subtle background tint, or nothing at all. Alignment and spacing define structure, not borders.
- Never render numbered steps as colored badges, circles, or chips. Use plain text numerals with type hierarchy (large, quiet numeral; the step title carries the weight).
- Size difference between headings and body text should be clear enough that headings alone map the page.
- Dialogs, sheets, dropdowns and other floating surfaces keep whatever separation they need to read against arbitrary backgrounds; this rule governs page content and cards, not overlay chrome.
