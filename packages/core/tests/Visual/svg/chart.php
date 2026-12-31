<?php

declare(strict_types=1);

use Quoin\{Column, Document, Page, Row, Svg, Text};
use Quoin\Style\Style;

use function Quoin\{mm, pt};

// Drawings with text, gradients, transforms, dashes and opacity, and the places where the PDF reads SVG differently from a browser.
$chart = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 220">
  <style>.l{font-size:12px;fill:#334155}.t{font-size:18px;font-weight:bold} g .l{fill:red}</style>
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#6366f1"/><stop offset="1" stop-color="#22d3ee"/></linearGradient>
    <radialGradient id="r"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#10b981"/></radialGradient>
    <rect id="b" width="20" height="20" fill="#f59e0b"/>
  </defs>
  <text class="t" x="200" y="20" text-anchor="middle">Average AVATAR scores, Tokyo</text>
  <g transform="translate(40 30)" opacity="0.3">
    <rect x="10" y="60" width="50" height="100" rx="6" fill="url(#g)"/>
    <rect x="90" y="20" width="50" height="140" fill="url(#g)" stroke="#312e81" stroke-width="2"/>
    <rect x="170" y="90" width="50" height="70" fill="#f59e0b" fill-opacity=".5"/>
    <circle cx="280" cy="90" r="45" fill="url(#r)" opacity=".6"/>
    <path d="M0 160H330M0 160V0" stroke="#334155" fill="none"/>
    <path d="M10 40C80 0 140 120 320 20" stroke="#e11d48" stroke-width="3" stroke-dasharray="8 4" fill="none"/>
    <polyline points="10,10 60,30 110,5" stroke="#0ea5e9" stroke-width="4"/>
    <text class="l" x="35" y="178" text-anchor="middle">Fall</text>
    <text class="l" x="220" y="178" text-anchor="end">Spring</text>
    <text class="l" transform="rotate(-90)" x="-80" y="-14" text-anchor="middle">Points</text>
  </g>
  <rect x="340" y="10" width="40" height="24" rx="8" fill="#e0e7ff" stroke="#4338ca"/>
  <use href="#b" x="350" y="180"/>
  <polygon points="300,200 320,170 340,200" fill="teal" display="none"/>
</svg>
SVG;
$offset = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-50 -20 100 40"><rect x="-50" y="-20" width="100" height="40" fill="#e2e8f0"/><circle r="26" fill="#4f46e5"/><text y="4" text-anchor="middle" font-size="12" fill="white">Center</text></svg>';

return Document::make(Page::a5()->margin(mm(12))->body(Column::make(
    Text::h3('Charts'),
    Svg::fromString($chart)->width(mm(120)),
    Row::make(
        Svg::fromString($offset)->width(mm(40))->height(mm(30)),
        Svg::fromString($chart)->width(mm(50))->apply(new Style(opacity: 0.5)),
    )->gap(pt(12)),
    Text::make('Letters spaced apart')->apply(new Style(letterSpacing: pt(2))),
)->gap(pt(10))));
