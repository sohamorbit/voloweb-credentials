module.exports = function renderPage({icon,escape,navigation,pages,page,position,contents,description,intro,article}) {
  const {group,id,title,label}=page
  const repo = 'https://github.com/sohamorbit/voloweb-credentials'
  const guide = repo + '/blob/main/docs/' + (id === 'index' ? 'README' : id) + '.md'
  const feature = `<section class="banner" aria-label="Quick start">
<div><h2>Set up your portal</h2><p>Choose your hosting method and create the first administrator.</p>
<a class="primary" href="install.html">Install on cPanel ${icon('ArrowRight',17)}</a></div>
<img src="assets/diploma.svg" alt="" width="260" height="202"></section>`
  const nav=Object.entries(navigation).map(([section,items])=>
    `<h2>${escape(section)}</h2>`+items.map(([slug,text,glyph])=>`<a href="${slug}.html"${slug===id?' aria-current="page"':''}>${icon(glyph,17)}${escape(text)}</a>`).join('')
  ).join('')
  const toc=contents.map(({hash,heading})=>`<a href="#${hash}">${escape(heading)}</a>`).join('')
  function pager(shift){
    const item=pages[position+shift]
    return item?`<a href="${item.id}.html"><small>${shift===1?'Next':'Previous'}</small><strong>${shift===1?'':icon('ArrowLeft',16)}${escape(item.label)}${shift===1?icon('ArrowRight',16):''}</strong></a>`:'<span></span>'
  }
  const fullTitle=escape(title)+' · '+(id==='index'?'Community documentation':'VoloWeb Credentials Docs')
  return `<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>${fullTitle}</title><meta name="description" content="${escape(description)}">
<meta name="color-scheme" content="light dark"><meta property="og:title" content="${fullTitle}">
<meta property="og:description" content="${escape(description)}">
<link rel="icon" href="assets/favicon.png"><link rel="stylesheet" href="assets/docs.css">
<script src="assets/theme.js"></script><script defer src="assets/search-index.js"></script><script defer src="assets/docs.js"></script></head>
<body>
<a href="#main" class="skip">Skip to guide</a>
<header><div class="top">
<button class="menu icon" aria-label="Open navigation" aria-expanded="false" aria-controls="navigation">${icon('Menu',22)}</button>
<a class="brand" href="index.html"><span class="wordmark"><img src="assets/voloweb.webp" width="150" height="33" alt="VoloWeb"><img class="night-letters" src="assets/wordmark-dark.png" width="150" height="33" alt="" aria-hidden="true"></span><span>Docs</span></a>
<button class="search" aria-label="Search documentation">${icon('Search',18)}<span>Search documentation</span><kbd>Ctrl K</kbd></button>
<div class="top-actions">
<a class="company" href="https://voloweb.io/">VoloWeb.io ${icon('ArrowUpRight',15)}</a>
<a class="github" href="${repo}" aria-label="VoloWeb Credentials on GitHub">${icon('Github',18)}<span>GitHub</span></a>
<button class="icon theme" aria-label="Toggle dark mode">${icon('Moon',20)}${icon('Sun',20)}</button></div>
</div></header>
<div class="layout">
<div class="shade" hidden></div>
<nav id="navigation" aria-label="Guides"><div class="edition">${icon('Layers',19)}<strong>Credentials</strong><span>v0.4.3</span></div>${nav}</nav>
<main id="main" tabindex="-1">
<div class="crumb"><a href="index.html" aria-label="Documentation home">${icon('House',16)}</a>${icon('ChevronRight',14)}<span>${escape(group)}</span>${icon('ChevronRight',14)}<b>${escape(label)}</b></div>
<article><h1>${escape(title)}</h1><div class="intro">${intro}</div>${id==='index'?feature:''}${article}</article>
<div class="pager">${pager(-1)}${pager(1)}</div>
<footer><span>VoloWeb Credentials · v0.4.3</span>
<a href="${guide}">Read on GitHub ${icon('ArrowUpRight',15)}</a>
<a href="#main">Back to top ${icon('ArrowUp',15)}</a></footer>
</main>
<aside><div class="toc-title">${icon('List',17)}On this page</div><div class="toc">${toc}</div>
<div class="extra"><button class="print">${icon('Printer',16)}Print this guide</button>
${id==='troubleshooting'?'':`<a href="troubleshooting.html">${icon('CircleHelp',16)}Troubleshooting</a>`}</div></aside>
</div>
<dialog id="finder" aria-label="Search documentation"><div class="input">${icon('Search',21)}<input type="search" placeholder="Search all guides…" aria-label="Search all guides" autocomplete="off" autofocus><button class="close" aria-label="Close search">Close</button></div>
<div class="result-label" role="status"></div><div class="results"></div>
<div class="keys"><span>↑ ↓ &nbsp; Navigate</span><span>↵ &nbsp; Open guide</span><span>Esc &nbsp; Close</span></div></dialog>
<dialog id="viewer" aria-label="Screenshot"><div><span class="hint"></span><button class="enlarge">Zoom in</button><button class="icon close" aria-label="Close image">${icon('X',22)}</button></div><section tabindex="0"></section><p></p></dialog>
</body></html>`
}
