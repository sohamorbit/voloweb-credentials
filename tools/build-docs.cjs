const fs = require('node:fs')
const {execFileSync} = require('node:child_process')
const icons = require('lucide')
const renderPage = require('./guide-layout.cjs')
process.chdir(__dirname + '/..')

const navigation = {
  'Getting started': [
    ['index','Overview','BookOpen','VoloWeb Credentials – Certificate Generator & Verification System'],
    ['install','Install on cPanel','Download','Install on cPanel'],
    ['approval','Site ownership','FileCheck','Confirm site ownership'],
    ['cloud','Cloud activation','Cloud','Activate VoloWeb Credentials Cloud'],
    ['vps','Install on a VPS','Server','Install on a VPS'],
    ['cron','Cron jobs','Clock3','Set up the cron job']
  ],
  'Administration': [
    ['branding','Branding & settings','Palette','Brand your portal'],
    ['access','Team access & modules','Users','Team access and modules'],
    ['signatures','Authorized signatures','PenLine','Authorized signatures']
  ],
  'Certificates': [
    ['templates','Template designer','PanelsTopLeft','Design a certificate'],
    ['issue','Issue a certificate','Award','Issue a certificate'],
    ['bulk','Bulk issuance','Files','Issue certificates in bulk'],
    ['verification','Public verification','ScanLine','Verify a certificate']
  ],
  'HR & communication': [
    ['hr','People & profiles','Contact','Manage HR profiles'],
    ['offers','Offers & signing','FileSignature','Offer letters and signing'],
    ['email','Email delivery','Mail','Set up email delivery']
  ],
  'Resources': [
    ['maintenance','Backups & updates','Database','Backups and updates'],
    ['troubleshooting','Troubleshooting','LifeBuoy','Troubleshooting'],
    ['development','Developer guide','CodeXml','Build from source']
  ]
}
const website = 'https://voloweb.io/docs/'
const guidePath = id => id === 'index' ? '' : id + '/'
const pages = Object.entries(navigation).flatMap(([group,entries]) =>
  entries.map(([id,label,glyph,title])=>({group,id,label,glyph,title})))
const escape = value => value.replaceAll('&','&amp;').replaceAll('"','&quot;').replaceAll('<','&lt;').replaceAll('>','&gt;')
const plain = html => html.replace(/<[^>]+>/g,' ').replaceAll('&amp;','&').replaceAll('&#039;',"'").replaceAll('&quot;','"').replace(/\s+/g,' ').trim()
function icon(name, size = 18) {
  if (!icons[name]) throw Error('Unknown icon '+name)
  const body = icons[name].map(([tag,attrs]) => '<'+tag+' '+Object.entries(attrs)
    .map(([key,value])=>key+'="'+escape(String(value))+'"').join(' ')+'/>').join('')
  return '<svg width="'+size+'" height="'+size+'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+body+'</svg>'
}
const sources = pages.map(({id})=>fs.readFileSync('tools/guides/'+id+'.md','utf8'))
const rendered = JSON.parse(execFileSync('php',['-r',String.raw`
require "vendor/autoload.php";
$parser = new League\CommonMark\GithubFlavoredMarkdownConverter(["html_input"=>"escape","allow_unsafe_links"=>false]);
echo json_encode(array_map(fn($text) => (string)$parser->convert($text), json_decode(stream_get_contents(STDIN))), JSON_THROW_ON_ERROR);
`], {input:JSON.stringify(sources)}))
const index = []
const featured = [
  ['branding','Customize your portal','Set your logo, colours and public details.'],
  ['issue','Issue a certificate','Review a draft and approve it.'],
  ['templates','Design a template','Position text, signatures and QR codes.'],
  ['verification','Verify a credential','Check an ID or scan a certificate.'],
  ['offers','Send an offer letter','Invite a candidate to review and sign.'],
  ['email','Connect your email','Test SMTP and enable delivery.']
]
const shortcuts = featured.map(([id,title,text]) => `<a href="${id}.html"><span class="glyph">${icon(pages.find(p=>p.id===id).glyph,21)}</span><span><strong>${title}</strong><small>${text}</small></span>${icon('ChevronRight',16)}</a>`).join('')

// GitHub version of the offline guide
function githubGuide(page, source) {
  const directory = Object.entries(navigation).map(([group, entries]) => {
    const links = entries.filter(([id]) => id !== 'index')
      .map(([id,label]) => '[' + label + '](' + id + '.md)')
    return '**' + group + '** — ' + links.join(' · ')
  }).join('\n\n')
  const body = source.replace('[GUIDES]', directory)
    .replace(/\]\(([\w-]+)\.html(?=[)#])/g, ']($1.md')
    .replace(/\]\(([\w-]+\.png)\)/g, '](assets/screens/$1)')
  const home = page.id === 'index' ? '' : '[← Handbook](README.md) · '
  const online = '[Read on VoloWeb](' + website + guidePath(page.id) + ')'
  const name = page.id === 'index' ? 'README' : page.id
  fs.writeFileSync('docs/' + name + '.md', home + online + '\n\n# ' + page.title + '\n\n' + body)
}

function figure(_,file,alt){
  const src='assets/screens/'+file
  const image=fs.readFileSync('docs/'+src)
  const width=image.readUInt32BE(16),height=image.readUInt32BE(20)
  return `<figure><a class="zoom" href="${src}" aria-label="Enlarge image. ${alt}"><img alt="${alt}" width="${width}" height="${height}" src="${src}" loading="lazy"><span>${icon('Expand',16)}</span></a><figcaption>${alt}</figcaption></figure>`
}

for (const [position, page] of pages.entries()) {
  githubGuide(page, sources[position])
  const {id,title,label}=page
  const contents = []
  const [intro,...sections]=rendered[position].split(/(?=<h2>)/g)
  const description=plain(intro)
  index.push({page:label,heading:title,url:id+'.html',words:description})
  const article = sections.map(section=>{
    const heading=plain(section.match(/<h2>(.+?)<\/h2>/)[1])
    const hash=heading.toLowerCase().replace(/['’]/g,'').replace(/[^a-z0-9]+/g,'-').replace(/-$/,'')
    const url=id+'.html#'+hash
    contents.push({hash,heading})
    index.push({page:label,heading,url,words:plain(section.replace('[GUIDES]',''))})
    return section.replace(/<h2>(.+?)<\/h2>/,`<h2 id="${hash}"><a href="#${hash}">$1</a></h2>`)
  }).join('').replace(/<p><img src="([\w-]+\.png)" alt="([^"]*)" \/><\/p>/g,figure)
    .replaceAll('<table>', '<div class="table" tabindex="0"><table>').replaceAll('</table>', '</table></div>')
    .replace('<p>[GUIDES]</p>','<div class="shortcuts">'+shortcuts+'</div>')
    .replaceAll('<pre>','<div class="snippet"><button class="copy" aria-label="Copy text">'+icon('Copy',16)+'<span>Copy</span></button><pre tabindex="0">').replaceAll('</pre>','</pre></div>')
  const html=renderPage({icon,escape,navigation,pages,page,position,contents,description,intro,article})
  if(/<img src="[\w-]+\.png"/.test(html)) throw Error('Unprocessed screenshot on '+id)
  fs.writeFileSync('docs/'+id+'.html',html)
}
fs.writeFileSync('docs/assets/search-index.js','window.guides='+JSON.stringify(index)+';\n')
console.log(pages.length+' pages, '+index.length+' search entries')

// Keep the offline handbook portable and publish clean URLs under /docs/.
if (process.argv.includes('--website')) {
  const output = 'dist/docs'
  const prefix = new URL(website).pathname
  const routes = new Map(pages.map(({id}) => [id + '.html', prefix + guidePath(id)]))
  function pagePath(link) {
    const [file, anchor] = link.split('#')
    if (!routes.has(file)) throw Error('Unknown guide: ' + file)
    return routes.get(file) + (anchor ? '#' + anchor : '')
  }
  if (fs.existsSync(output) && fs.readdirSync(output).length) {
    throw Error('Build into an empty dist/docs folder.')
  }
  fs.mkdirSync(output, {recursive:true})
  fs.cpSync('docs/assets', output + '/assets', {recursive:true})
  const urls = []
  for (const {id} of pages) {
    const url = website + guidePath(id)
    const dir = output + '/' + guidePath(id)
    fs.mkdirSync(dir, {recursive:true})
    const html = fs.readFileSync('docs/' + id + '.html', 'utf8')
      .replace(/href="([\w-]+\.html(?:#[^"]+)?)"/g, (_, link) => 'href="' + pagePath(link) + '"')
      .replace(/(src|href)="assets\//g, '$1="' + prefix + 'assets/')
      .replace('</head>', `\n<link rel="canonical" href="${url}">\n<meta property="og:url" content="${url}">\n</head>`)
    fs.writeFileSync(dir + 'index.html', html)
    urls.push('  <url><loc>' + escape(url) + '</loc></url>')
  }
  const search = index.map(entry => ({...entry, url: pagePath(entry.url)}))
  fs.writeFileSync(output + '/assets/search-index.js', 'window.guides=' + JSON.stringify(search) + ';\n')
  fs.writeFileSync(output + '/sitemap.xml', [
    '<?xml version="1.0" encoding="UTF-8"?>',
    '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
    ...urls,
    '</urlset>', ''
  ].join('\n'))
}
