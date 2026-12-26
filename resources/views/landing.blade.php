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
{{-- Motion (landing.js) plays sections in; until it starts, they wait hidden. Without motion, or if the script fails, nothing is hidden for long. --}}
<script>if (!matchMedia('(prefers-reduced-motion: reduce)').matches) document.documentElement.classList.add('lp-motion');</script>
<link rel="preconnect" href="https://tile.openstreetmap.org">
<link rel="preload" as="image" href="{{ asset('images/landing/riverside-1500.webp') }}" imagesrcset="{{ asset('images/landing/riverside-800.webp') }} 800w, {{ asset('images/landing/riverside-1500.webp') }} 1500w" imagesizes="(max-width: 1360px) 100vw, 1320px">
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

@php
    // Photos from BISU extension activities, cropped from the campuses' own posts (public/images/landing).
    $img = fn (string $name, int $width) => asset("images/landing/{$name}-{$width}.webp");
    $work = [
        ['pangas-falls', [700, 1200], 1200, 502, 'Growing Green Futures: riparian tree growing', 'Bilar Campus', 'Extension staff holding seedlings at the Pangas Falls sign', 'wide'],
        ['planting-kneel', [586], 586, 1360, 'Planting along the riverbank', 'Bilar Campus', 'A staff member kneeling beside a newly planted seedling', 'tall'],
        ['reading', [700, 1200], 1200, 900, 'Reading session with pupils', null, 'A student reading a picture book with three pupils at a school canteen table', ''],
        ['ccis-group', [800, 1400], 1400, 509, 'Training by the College of Computing and Information Sciences', 'Balilihan Campus', 'Participants and CCIS faculty after a training in a classroom', 'wide'],
        ['net-weaving', [700, 1200], 1200, 494, 'Threading Success: net weaving workshop', 'Bilar Campus', 'Participants of the net weaving workshop seated together under a tent', ''],
    ];
@endphp

<header class="topbar" id="top"><div class="wrap">
  <nav class="nav" aria-label="Main">
    <a class="brand" href="#top"><img src="{{ asset('images/brand/extrack-mark-reversed.svg') }}" alt="" width="40" height="40"><b translate="no">EXTRACK</b></a>
    <div class="links"><a href="#features">What it does</a><a href="#work">The work</a><a href="#how">How it works</a><a href="#campuses">Campuses</a></div>
    <x-shell.theme-toggle />
    <a class="btn gold sm" href="{{ url('/login') }}">Sign in</a>
  </nav>
</div></header>

<main id="main" tabindex="-1">
<section class="hero">
  <div class="wrap hero-copy">
    <div>
      <p class="org">Bohol Island State University, Extension Services</p>
      <h1>One view of every barangay we serve.</h1>
    </div>
    <div class="hero-side">
      <p class="lead">EXTRACK keeps every campus’s completed extension services in one place, with their accomplishment reports, documents and photos. Find any service by barangay, campus or year, see it on the map, and export reports.</p>
      <div class="cta">
        <a class="btn gold" href="{{ url('/login') }}">Sign in to EXTRACK</a>
        <a class="btn line" href="#how">See how it works</a>
      </div>
      <p class="note">For each campus’s uploaders, the Campus Directors and the University President. Accounts are issued by the University President.</p>
    </div>
  </div>
  <figure class="hero-photo"><div class="hero-frame">
    <img src="{{ $img('riverside', 1500) }}" srcset="{{ $img('riverside', 800) }} 800w, {{ $img('riverside', 1500) }} 1500w"
         sizes="(max-width: 1360px) 100vw, 1320px" width="1500" height="588" fetchpriority="high"
         alt="BISU Bilar Campus extension staff seated together by the river during a tree growing activity">
  </div></figure>
</section>

<section class="s" id="features"><div class="wrap">
  <div class="s-head">
    <h2>Every report, kept where it can be found.</h2>
    <p>Extension records used to live in separate folders on separate campuses. EXTRACK brings them into one repository, so each office can see what has been done and where.</p>
  </div>

  <div class="features">
    <article class="feature">
      <div class="feature-media">
        <img src="{{ $img('net-seminar', 1200) }}" srcset="{{ $img('net-seminar', 700) }} 700w, {{ $img('net-seminar', 1200) }} 1200w"
             sizes="(max-width: 900px) 100vw, 640px" width="1200" height="524" loading="lazy"
             alt="A speaker presenting to participants seated under a tent">
        <div class="record" role="group" aria-label="Example of an uploaded service record">
          <span class="record-kind">Accomplishment report · Scanned copy, PDF</span>
          <b>Threading Success: A Hands-on Net Weaving Workshop</b>
          <dl>
            <div><dt>Campus</dt><dd>Bilar</dd></div>
            <div><dt>Files</dt><dd>Attendance sheet, 2 photos</dd></div>
            <div><dt>Status</dt><dd><span class="pill">Published</span> BIL-2026-014</dd></div>
          </dl>
        </div>
      </div>
      <div class="feature-copy">
        <h3>Upload a soft copy or a scan.</h3>
        <p>A campus uploads the accomplishment report as it is, a soft copy or a scanned copy, then adds the barangays, dates and people reached, with the attendance sheets and photos. A phone can scan paper pages straight into the record.</p>
        <p class="aside">Files stay private to signed-in users.</p>
      </div>
    </article>

    <article class="feature">
      <div class="feature-media">
        <img src="{{ $img('ccis-class', 1080) }}" sizes="(max-width: 900px) 100vw, 640px" width="1080" height="605" loading="lazy"
             alt="A presenter pointing at a screen in a computer classroom">
      </div>
      <div class="feature-copy">
        <h3>Search across campuses, then export.</h3>
        <p>Find a service by title, barangay, code or year, and open its report and photos. Filter the repository by year, campus or category, then export the results as a PDF or for Excel.</p>
      </div>
    </article>

    <article class="feature">
      <div class="feature-media">
        <img src="{{ $img('reading-table', 1200) }}" srcset="{{ $img('reading-table', 700) }} 700w, {{ $img('reading-table', 1200) }} 1200w"
             sizes="(max-width: 900px) 100vw, 640px" width="1200" height="900" loading="lazy"
             alt="A BISU student reading a booklet with two pupils at a wooden table">
      </div>
      <div class="feature-copy">
        <h3>Every campus on one map.</h3>
        <p>See the barangays each campus has served on a map of Bohol, and filter the services by campus, category or year.</p>
        <a class="text-link" href="#campuses">See the six campuses</a>
      </div>
    </article>
  </div>
</div></section>

<section class="s band" id="work"><div class="wrap">
  <div class="s-head">
    <h2>The work behind the records.</h2>
    <p>Workshops, tree growing, reading sessions and trainings across BISU campuses. Each one ends as a report that EXTRACK keeps.</p>
  </div>
  <div class="gallery">
    @foreach ($work as [$name, $widths, $w, $h, $title, $campus, $alt, $shape])
      <figure @class(['shot', $shape => $shape !== ''])>
        <img src="{{ $img($name, end($widths)) }}"
             @if (count($widths) > 1) srcset="{{ collect($widths)->map(fn ($width) => $img($name, $width).' '.$width.'w')->join(', ') }}" @endif
             sizes="(max-width: 520px) 100vw, (max-width: 900px) 50vw, 600px" width="{{ $w }}" height="{{ $h }}" loading="lazy" alt="{{ $alt }}">
        <figcaption><b>{{ $title }}</b>@if ($campus)<span>{{ $campus }}</span>@endif</figcaption>
      </figure>
    @endforeach
  </div>
</div></section>

<section class="s" id="how"><div class="wrap">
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

<section class="s band" id="campuses"><div class="wrap campus-grid">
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

<section class="closing">
  <img src="{{ $img('planting-hands', 882) }}" width="882" height="742" loading="lazy" alt="">
  <div class="wrap row"><h2>Ready to upload this term’s reports?</h2><a class="btn gold" href="{{ url('/login') }}">Sign in to EXTRACK</a></div>
</section>
</main>

<footer><div class="wrap"><span>EXTRACK, Research, Innovation and Extension Office</span><span>Bohol Island State University</span></div></footer>

</body>
</html>
