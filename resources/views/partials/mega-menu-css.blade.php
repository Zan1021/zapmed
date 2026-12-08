<style>
        .zm-mega-panel {
            background: #FFFFFF;
            border-top: 1px solid rgba(32, 62, 62, 0.07);
            border-bottom: 1px solid rgba(32, 62, 62, 0.09);
            box-shadow: 0 24px 54px rgba(32, 62, 62, 0.10);
            font-family: 'Manrope', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        .zm-mega-inner {
            max-width: 1240px;
            margin: 0 auto;
            padding: 28px 32px 32px;
            display: grid;
            grid-template-columns: minmax(0, 1.85fr) minmax(270px, 0.85fr);
            gap: 28px;
            align-items: stretch;
        }
        .zm-mega-eyebrow {
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: #2E767F;
            margin: 0 0 14px;
        }
        .zm-mega-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }
        .zm-mega-tile {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 11px 14px;
            border-radius: 16px;
            background: #FFFFFF;
            border: 1px solid rgba(32, 62, 62, 0.09);
            text-decoration: none;
            transition: background-color 0.18s ease, border-color 0.18s ease;
        }
        .zm-mega-tile:hover {
            background: #F4F0E7;
            border-color: rgba(46, 118, 127, 0.34);
        }
        .zm-mega-thumb {
            position: relative;
            width: 48px;
            height: 48px;
            border-radius: 12px;
            overflow: hidden;
            flex-shrink: 0;
            border-bottom: 3px solid var(--zm-accent, #2E767F);
            background: #F4F0E7;
        }
        .zm-mega-thumb img {
            width: 48px;
            height: 48px;
            object-fit: cover;
            display: block;
        }
        .zm-mega-text {
            min-width: 0;
            flex: 1;
        }
        .zm-mega-title {
            display: block;
            font-size: 14.5px;
            font-weight: 600;
            color: #203E3E;
            line-height: 1.25;
            margin-bottom: 2px;
        }
        .zm-mega-desc {
            display: block;
            font-size: 12.5px;
            color: #526E60;
            line-height: 1.35;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .zm-mega-arrow {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: #F4F0E7;
            color: #203E3E;
            display: grid;
            place-items: center;
            font-size: 12px;
            flex-shrink: 0;
            transition: background-color 0.18s ease, color 0.18s ease;
        }
        .zm-mega-tile:hover .zm-mega-arrow {
            background: #203E3E;
            color: #FFFFFF;
        }
        .zm-mega-tile-accent {
            background: #203E3E;
            border-color: #203E3E;
        }
        .zm-mega-tile-accent:hover {
            background: #2E767F;
            border-color: #2E767F;
        }
        .zm-mega-tile-accent .zm-mega-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.12);
            color: #F4F0E7;
            display: grid;
            place-items: center;
            flex-shrink: 0;
        }
        .zm-mega-tile-accent .zm-mega-title { color: #FFFFFF; }
        .zm-mega-tile-accent .zm-mega-desc { color: rgba(244, 240, 231, 0.78); }
        .zm-mega-tile-accent .zm-mega-arrow {
            background: rgba(255, 255, 255, 0.16);
            color: #FFFFFF;
        }
        .zm-mega-tile-accent:hover .zm-mega-arrow {
            background: #FFFFFF;
            color: #203E3E;
        }
        .zm-mega-aside {
            background: #F4F0E7;
            border-radius: 20px;
            padding: 22px 24px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            border: 1px solid rgba(32, 62, 62, 0.06);
        }
        .zm-mega-aside h3 {
            font-size: 21px;
            font-weight: 500;
            line-height: 1.22;
            letter-spacing: -0.025em;
            color: #203E3E;
            margin: 0 0 14px;
        }
        .zm-mega-aside h3 em {
            font-family: 'Prata', Georgia, serif;
            font-style: normal;
            font-weight: 400;
            font-size: 0.88em;
            color: #2E767F;
        }
        .zm-mega-points {
            list-style: none;
            padding: 0;
            margin: 0 0 18px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .zm-mega-points li {
            display: flex;
            align-items: flex-start;
            gap: 9px;
            font-size: 12.5px;
            line-height: 1.45;
            color: #526E60;
        }
        .zm-mega-points li strong {
            display: block;
            color: #203E3E;
            font-weight: 600;
        }
        .zm-mega-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #2E767F;
            margin-top: 6px;
            flex-shrink: 0;
        }
        .zm-mega-aside-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding-top: 14px;
            border-top: 1px solid rgba(32, 62, 62, 0.10);
        }
        .zm-mega-cta {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 16px;
            border-radius: 999px;
            background: #203E3E;
            color: #FFFFFF;
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none;
            transition: background-color 0.18s ease;
        }
        .zm-mega-cta:hover { background: #2E767F; }
        .zm-mega-sublink {
            font-size: 12.5px;
            font-weight: 600;
            color: #2E767F;
            text-decoration: none;
        }
        .zm-mega-sublink:hover { color: #203E3E; text-decoration: underline; }
    </style>
