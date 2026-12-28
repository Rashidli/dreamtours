{{-- Shared look of receipts, statements and invoices. --}}
<style>
  @page { margin: 36px 40px; }
  body { font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif; color: #1f2430; font-size: 12px; margin: 0; background: #fff; }
  .page { max-width: 760px; margin: 0 auto; padding: {{ $forPdf ? '0' : '32px 24px' }}; }
  .brand { background: #141824; color: #fff; padding: 16px 20px; border-bottom: 4px solid #f80a6a; }
  .brand:after { content: ''; display: block; clear: both; }
  .brand .name { font-size: 20px; font-weight: bold; letter-spacing: 2px; }
  .brand .name span { color: #f80a6a; }
  .brand .doc { float: right; text-align: right; font-size: 11px; color: #c9ccd4; }
  .brand .doc b { color: #fff; font-size: 14px; }
  h2 { font-size: 15px; margin: 22px 0 8px; color: #141824; }
  table { width: 100%; border-collapse: collapse; }
  .grid td { padding: 3px 0; vertical-align: top; }
  .grid td.label { color: #6b7280; width: 34%; }
  .lines th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .5px; color: #6b7280; border-bottom: 1px solid #d9dce2; padding: 6px 4px; }
  .lines td { border-bottom: 1px solid #eef0f3; padding: 6px 4px; }
  .lines th.num { text-align: right; }
  .num { text-align: right; white-space: nowrap; }
  .cap { font-size: 10px; text-transform: uppercase; letter-spacing: .5px; color: #9aa0ad; }
  .muted { color: #9aa0ad; }
  .struck { text-decoration: line-through; color: #9aa0ad; }
  .totals { width: 52%; margin-left: 48%; margin-top: 10px; }
  .totals td { padding: 4px; }
  .totals .strong td { font-weight: bold; border-top: 2px solid #1f2430; font-size: 13px; }
  .stamp { display: inline-block; border: 2px solid #17663a; color: #17663a; padding: 4px 10px; font-weight: bold; font-size: 13px; letter-spacing: 1px; }
  .stamp.refund { border-color: #a11a1a; color: #a11a1a; }
  .footer { margin-top: 28px; padding-top: 10px; border-top: 1px solid #eef0f3; font-size: 10px; color: #6b7280; }
  .toolbar { text-align: right; margin-bottom: 12px; }
  .toolbar a, .toolbar button { font: inherit; font-size: 13px; padding: 7px 14px; border-radius: 6px; border: 1px solid #0f9cf3; background: #0f9cf3; color: #fff; text-decoration: none; cursor: pointer; margin-left: 6px; }
  .toolbar a.light { background: #fff; color: #0f9cf3; }
  @media print { .toolbar { display: none; } .page { padding: 0; } }
</style>
