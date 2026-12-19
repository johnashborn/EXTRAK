<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>EXTRACK · BISU Extension Services</title>
<meta name="description" content="EXTRACK keeps the completed extension services of every Bohol Island State University campus in one place: their accomplishment reports, documents and photos, searchable and on one map.">
<meta name="theme-color" media="(prefers-color-scheme: light)" content="#272150">
<meta name="theme-color" media="(prefers-color-scheme: dark)" content="#0E0C24">
@include('partials.favicons')
@include('partials.theme')
<link rel="preconnect" href="https://tile.openstreetmap.org">
@vite(['resources/css/landing.css', 'resources/js/landing.js'])
</head>
<body>
<a class="skip" href="#main">Skip to main content</a>
{{-- Stylized Bohol outline: the campus map's drawing until the real map loads, or if it cannot --}}
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
  <defs>
    <path id="bohol" d="M18 78C14 62 28 50 40 40C52 30 66 24 82 22C100 18 116 12 134 14C150 15 164 20 176 32C186 44 190 58 186 72C183 86 188 98 194 108C190 116 176 114 166 112C150 116 138 122 122 122C104 124 88 118 72 118C58 118 48 112 38 108C28 104 20 94 18 78Z"/>
    <ellipse id="panglao" cx="30" cy="121" rx="10" ry="4.5" transform="rotate(-12 30 121)"/>
  </defs>
</svg>

<header class="topbar" id="top"><div class="wrap">
  <nav class="nav" aria-label="Main">
    <a class="brand" href="#top"><img src="{{ asset('images/brand/extrack-mark-reversed.svg') }}" alt="" width="40" height="40"><b translate="no">EXTRACK</b></a>
    <div class="links"><a href="#features">What it does</a><a href="#how">How it works</a><a href="#campuses">Campuses</a></div>
    <x-shell.theme-toggle />
    <a class="btn gold sm" href="{{ url('/login') }}">Sign in</a>
  </nav>
</div></header>

<main id="main" tabindex="-1">
<section class="hero">
  <div class="wrap">
    <div class="hero-copy">
      <p class="org">Bohol Island State University, Extension Services</p>
      <h1>One view of every barangay we serve.</h1>
      <p class="lead">EXTRACK keeps every campus’s completed extension services in one place, with their accomplishment reports, documents and photos. Find any service by barangay, campus or year, see it on the map, and export reports.</p>
      <div class="cta">
        <a class="btn gold" href="{{ url('/login') }}">Sign in to EXTRACK</a>
        <a class="btn line" href="#how">See how it works</a>
      </div>
      <p class="note">For each campus’s uploaders, the Campus Directors and the University President. Accounts are issued by the University President.</p>
    </div>
  </div>
  {{-- The BISU campus gate, drawing itself: a faint pencil layer, then the ink sweeping across, then the seal on the
       gate lighting up gold. Pure CSS (landing.css); with reduced motion it is simply shown finished. --}}
  <div class="gate" aria-hidden="true">
    <span class="gate-pencil"></span>
    <span class="gate-ink"></span>
    <span class="gate-seal"></span>
  </div>
</section>

<section class="s" id="features"><div class="wrap">
  <div class="s-head">
    <h2>Every report, kept where it can be found.</h2>
    <p>Extension records used to live in separate folders on separate campuses. EXTRACK brings them into one repository, so each office can see what has been done and where.</p>
  </div>

  <div class="check">
    <div class="check-copy">
      <h3>Upload a soft copy or a scan.</h3>
      <p>A campus uploads the accomplishment report as it is, a soft copy or a scanned copy, then adds the barangays, dates and people reached, with the attendance sheets and photos. Files stay private to signed-in users.</p>
    </div>
    <div class="compare" role="group" aria-label="Example of an uploaded service record">
      <div class="pair">
        <article><span>Accomplishment report</span><p>Seaweed farming training for coastal women. Scanned copy, PDF.</p></article>
        <article><span>Supporting files</span><p>Attendance sheet (soft copy), two photos of the planting lines and the first harvest.</p></article>
      </div>
      <dl class="factors">
        <div><dt>Barangay</dt><dd>Sampoloc, Calape</dd></div>
        <div><dt>Reached</dt><dd>38 women</dd></div>
        <div><dt>Status</dt><dd>Published as CAL-2026-019</dd></div>
      </dl>
    </div>
  </div>

  <ul class="more">
    <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-6.5-5.7-6.5-11a6.5 6.5 0 0 1 13 0c0 5.3-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/></svg><h3>Every campus on one map</h3><p>See the completed services of all campuses, and filter them by campus, category or year.</p></li>
    <li><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6"/><path d="m20 20-4.5-4.5"/></svg><h3>Search across campuses</h3><p>Find a service by title, barangay, code or year, then open its report and photos.</p></li>
    <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3.5h7l4 4v13H7z"/><path d="M14 3.5v4h4M10 13h5M10 16.5h5"/></svg><h3>Consolidated reports</h3><p>Filter the repository by year, campus or category, then export the results as a PDF or for Excel.</p></li>
  </ul>
</div></section>

<section class="s band" id="how"><div class="wrap">
  <div class="s-head">
    <h2>From upload to report.</h2>
    <p>Each record keeps its files and its history, so anyone reviewing it can see who added what.</p>
  </div>
  <ol class="steps">
    <li><i>1</i><h3>Upload</h3><p>The campus uploads the accomplishment report, as a soft copy or a scanned copy.</p></li>
    <li><i>2</i><h3>Describe</h3><p>They fill in the title, barangays, dates and people reached, and add attendance sheets and photos.</p></li>
    <li><i>3</i><h3>Publish</h3><p>The record gets its reference code and joins the repository, where every campus can find it.</p></li>
    <li><i>4</i><h3>Report</h3><p>The University President and the campuses search, map and export reports across all campuses.</p></li>
  </ol>
</div></section>

<section class="s" id="campuses"><div class="wrap campus-grid">
  <div class="s-head">
    <h2>One record across the university.</h2>
    <p>The repository stays when people change, so the next team starts from what was already done.</p>
    <ul class="campus-list"><li>Main Campus, Tagbilaran</li><li>Balilihan Campus</li><li>Bilar Campus</li><li>Calape Campus</li><li>Candijay Campus</li><li>Clarin Campus</li></ul>
  </div>
  <div class="campus-map-wrap">
  <div class="campus-live live-map" id="campus-live" role="img" aria-hidden="true" aria-label="Map of Bohol showing the six BISU campuses"></div>
  <svg class="campus-map" viewBox="0 0 210 135" role="img" aria-label="Map of Bohol showing the six BISU campuses">
    <use href="#bohol" class="land"/><use href="#panglao" class="land"/>
    <g class="pins">
      <g transform="translate(40 102)"><circle r="3.4"/><text x="-6" y="13" text-anchor="middle">Main</text></g>
      <g transform="translate(62 76)"><circle r="3.4"/><text x="0" y="-7" text-anchor="middle">Balilihan</text></g>
      <g transform="translate(96 96)"><circle r="3.4"/><text x="0" y="-7" text-anchor="middle">Bilar</text></g>
      <g transform="translate(44 46)"><circle r="3.4"/><text x="-7" y="-7" text-anchor="middle">Calape</text></g>
      <g transform="translate(80 30)"><circle r="3.4"/><text x="0" y="-7" text-anchor="middle">Clarin</text></g>
      <g transform="translate(168 100)"><circle r="3.4"/><text x="0" y="-7" text-anchor="middle">Candijay</text></g>
    </g>
  </svg>
  </div>
</div></section>

<section class="closing"><div class="wrap row"><h2>Ready to upload this term’s reports?</h2><a class="btn gold" href="{{ url('/login') }}">Sign in to EXTRACK</a></div></section>
</main>

<footer><div class="wrap"><span>EXTRACK, Research, Innovation and Extension Office</span><span>Bohol Island State University</span></div></footer>

</body>
</html>
