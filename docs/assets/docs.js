'use strict'
const one = selector => document.querySelector(selector)
const all = selector => [...document.querySelectorAll(selector)]
const nav = one('nav')
const menu = one('.menu')
const backdrop = one('.shade')
const theme = one('.theme')
const narrow = matchMedia('(max-width:900px)')

function setDrawer(open) {
  document.body.classList.toggle('drawer', open)
  menu.setAttribute('aria-expanded', String(open))
  menu.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation')
  backdrop.hidden = !open
  one('main').inert = open
  if (open) nav.querySelector('[aria-current]').focus()
}
menu.onclick = () => setDrawer(backdrop.hidden)
backdrop.onclick = () => {setDrawer(false);menu.focus()}
narrow.addEventListener('change', () => setDrawer(false))
theme.onclick = () => {
  const mode = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark'
  document.documentElement.dataset.theme = mode
  try {localStorage.setItem('vw-docs-theme',mode)} catch {}
}
const selected = nav.querySelector('[aria-current]')
if (!narrow.matches && selected.getBoundingClientRect().bottom > innerHeight - 30)
  nav.scrollTop = selected.offsetTop - nav.clientHeight / 2

const finder = one('#finder')
const input = finder.querySelector('input')
const results = one('.results')
let selection = 0
function highlight(number) {
  const links = [...results.children]
  if (!links.length) return
  selection = (number + links.length) % links.length
  links.forEach((link,i)=>{
    if(i===selection) link.setAttribute('aria-current','true')
    else link.removeAttribute('aria-current')
  })
  links[selection].scrollIntoView({block:'nearest'})
}
function search() {
  const query = input.value.toLowerCase().trim()
  const terms = query.split(/\s+/)
  const hits = window.guides.map(entry=>{
    const heading = entry.heading.toLowerCase()
    const label = entry.page.toLowerCase()
    const body = entry.words.toLowerCase()
    const scores = terms.map(t=>heading.includes(t)?10:label.includes(t)?5:body.includes(t)?1:0)
    const score = scores.includes(0) ? 0 : scores.reduce((a,b)=>a+b,0)+(heading.includes(query)?10:0)
    return {...entry,score}
  }).filter(entry=>query ? entry.score>0 : !entry.url.includes('#'))
    .sort((a,b)=>b.score-a.score)
  results.replaceChildren()
  one('.result-label').textContent = !query ? 'All guides' : hits.length ?
    hits.length + (hits.length===1?' result':' results') : 'No matching guides. Try “setup code”, “SMTP” or “draft”.'
  for(const entry of hits) {
    const link = document.createElement('a')
    link.href = entry.url
    link.textContent = entry.heading
    const context = document.createElement('small')
    context.textContent = entry.page
    link.append(context)
    link.onclick = ()=> finder.close()
    results.append(link)
  }
  highlight(0)
}
function openSearch() {
  setDrawer(false)
  input.value = ''
  finder.showModal()
  input.focus()
  search()
}
one('.search').onclick = openSearch
input.oninput = search
input.onkeydown = event=>{
  if (['ArrowDown','ArrowUp','Enter'].includes(event.key)) {
    event.preventDefault()
    if (event.key==='Enter') results.children[selection]?.click()
    else highlight(selection + (event.key==='ArrowDown'?1:-1))
  }
}
if (/Mac|iPhone|iPad/.test(navigator.platform)) one('kbd').textContent='⌘ K'
document.addEventListener('keydown',event=>{
  if (!one('dialog[open]') && (event.ctrlKey||event.metaKey) && event.key.toLowerCase()==='k') {
    event.preventDefault()
    openSearch()
  }
  if (event.key==='Escape' && !backdrop.hidden) {setDrawer(false);menu.focus()}
})
for(const dialog of all('dialog')){
  dialog.querySelector('.close').onclick = ()=>dialog.close()
  dialog.onclick = e=>{
    if(e.target!==dialog) return
    const rect=dialog.getBoundingClientRect()
    if(e.clientX<rect.left || e.clientX>rect.right || e.clientY<rect.top || e.clientY>rect.bottom) dialog.close()
  }
}
const viewer = one('#viewer')
const picture = new Image()
const zoom = viewer.querySelector('.enlarge')
const frame = viewer.querySelector('section')
let focalPoint = [.5,.4]
function setZoom(enlarged) {
  viewer.classList.toggle('large', enlarged)
  viewer.querySelector('.hint').textContent = enlarged && innerWidth < 760 ? 'Swipe to explore' : ''
  zoom.textContent = enlarged ? 'Fit image' : 'Zoom in'
  frame.scrollTo(
    picture.clientWidth * focalPoint[0] - frame.clientWidth / 2,
    picture.clientHeight * focalPoint[1] - frame.clientHeight / 2
  )
}
zoom.onclick = () => setZoom(!viewer.classList.contains('large'))
picture.onclick = event => {
  focalPoint = [event.offsetX / picture.clientWidth, event.offsetY / picture.clientHeight]
  zoom.click()
}
for (const link of all('.zoom')) {
  link.onclick = async event => {
    if (event.ctrlKey || event.metaKey || event.shiftKey) return
    event.preventDefault()
    const image = link.querySelector('img')
    const box = image.getBoundingClientRect()
    focalPoint = event.detail && event.target === image
      ? [(event.clientX-box.left)/box.width, (event.clientY-box.top)/box.height]
      : [.5,.4]
    if (!picture.isConnected) frame.append(picture)
    picture.src = link.href
    picture.alt = image.alt
    viewer.querySelector('p').textContent = picture.alt
    try { await picture.decode() } catch { location.href=link.href;return }
    if (viewer.open) return
    viewer.showModal()
    setZoom(innerWidth < 760 && image.naturalWidth > innerWidth)
    frame.focus()
  }
}
for(const button of all('.copy')){
  button.onclick=async()=>{
    const code = button.parentNode.querySelector('code')
    const label = button.querySelector('span')
    try{
      await navigator.clipboard.writeText(code.textContent.trim())
      label.textContent='Copied'
    }catch{
      const range=document.createRange()
      range.selectNodeContents(code)
      const selection=window.getSelection()
      selection.removeAllRanges()
      selection.addRange(range)
      label.textContent='Select & copy'
      try{if(document.execCommand('copy')) label.textContent='Copied'}catch{}
    }
    setTimeout(()=>{label.textContent='Copy'},2200)
  }
}
const headings=all('article h2[id]')
const links=all('.toc a')
function readPosition(){
  let active=0
  headings.forEach((heading,i)=>{if(heading.getBoundingClientRect().top < 150) active=i})
  if(scrollY + innerHeight >= document.documentElement.scrollHeight - 3) active=links.length-1
  links.forEach((link,i)=>{
    if(i===active) link.setAttribute('aria-current','location')
    else link.removeAttribute('aria-current')
  })
}
readPosition()
window.addEventListener('scroll',readPosition,{passive:true})
window.addEventListener('resize',readPosition)
one('.print').onclick = ()=>window.print()
window.addEventListener('beforeprint',()=>all('figure img').forEach(img=>img.loading='eager'))
