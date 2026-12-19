<#
  Generates the Sentinel territory flag artwork in the website colours.

    powershell -ExecutionPolicy Bypass -File tools\make-flag-art.ps1

  Output: sentinel-ui\art\flag\sentinel_flag_co.png (1024x512). Same image every run.
  Convert to .paa with DayZ Tools' ImageToPAA before packing.
#>
param([string]$OutDir = (Join-Path $PSScriptRoot '..\sentinel-ui\art\flag'))
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing
Add-Type -ReferencedAssemblies System.Drawing -TypeDefinition @'
using System;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Drawing.Imaging;
using System.Runtime.InteropServices;
public static class FlagArt
{
    const int W = 1024, H = 512;
    static Color Blue = Color.FromArgb(56, 189, 248), Blue2 = Color.FromArgb(38, 121, 255), Dark = Color.FromArgb(7, 16, 31);

    // Dashboard favicon shield, centred on cx,cy; s = scale (shield is 38x48 units).
    static GraphicsPath Shield(float cx, float cy, float s)
    {
        Func<float, float, PointF> P = (x, y) => new PointF(cx + (x - 32) * s, cy + (y - 32) * s);
        var p = new GraphicsPath();
        p.AddLine(P(32, 8), P(51, 16)); p.AddLine(P(51, 16), P(51, 31));
        p.AddBezier(P(51, 31), P(51, 43), P(43, 52), P(32, 56));
        p.AddBezier(P(32, 56), P(21, 52), P(13, 43), P(13, 31));
        p.AddLine(P(13, 31), P(13, 16)); p.CloseFigure();
        return p;
    }
    // Text scaled so its ink is exactly h high and centred on cx,cy.
    static GraphicsPath Text(string t, string font, FontStyle st, float cx, float cy, float h)
    {
        var p = new GraphicsPath(); p.AddString(t, new FontFamily(font), (int)st, 200, new PointF(0, 0), StringFormat.GenericTypographic);
        var b = p.GetBounds(); float k = h / b.Height;
        var m = new Matrix(); m.Translate(cx, cy); m.Scale(k, k); m.Translate(-(b.X + b.Width / 2), -(b.Y + b.Height / 2)); p.Transform(m);
        return p;
    }
    static void Emblem(Graphics g, float cx, float cy, float s, Color outline)
    {
        var sh = Shield(cx, cy, s); var r = sh.GetBounds();
        using (var p = new Pen(outline, s * 2.2f) { LineJoin = LineJoin.Round }) g.DrawPath(p, sh);
        using (var b = new LinearGradientBrush(r, Blue, Blue2, 45f)) g.FillPath(b, sh);
        g.FillPath(Brushes.White, Text("S", "Arial", FontStyle.Bold, cx, cy - s, s * 19));
    }
    static void Word(Graphics g, float cx, float cy, float h, Color fill, Color edge)
    {
        var t = Text("SENTINEL", "Impact", FontStyle.Regular, cx, cy, h);
        using (var p = new Pen(edge, h * 0.12f) { LineJoin = LineJoin.Round }) g.DrawPath(p, t);
        using (var b = new SolidBrush(fill)) g.FillPath(b, t);
    }
    // Multiplies soft fold shading and a fine weave over the art.
    static void Cloth(Bitmap bmp)
    {
        var d = bmp.LockBits(new Rectangle(0, 0, W, H), ImageLockMode.ReadWrite, PixelFormat.Format32bppArgb);
        var px = new byte[W * H * 4]; Marshal.Copy(d.Scan0, px, 0, px.Length); var r = new Random(7);
        for (int y = 0; y < H; y++) for (int x = 0; x < W; x++)
        {
            double f = Math.Sin(x / 95.0 + y / 210.0 + 1.3 * Math.Sin(y / 130.0)) * 0.10 + Math.Sin(x / 41.0 - y / 160.0 + Math.Sin(y / 70.0)) * 0.05;
            double k = 0.90 + f + (((x + y) & 2) == 0 ? 0.012 : -0.012) + (r.NextDouble() - 0.5) * 0.05;
            int i = (y * W + x) * 4; for (int c = 0; c < 3; c++) px[i + c] = (byte)Math.Max(0, Math.Min(255, px[i + c] * k + f * 26));
        }
        Marshal.Copy(px, 0, d.Scan0, px.Length); bmp.UnlockBits(d);
    }
    public static Bitmap Make()
    {
        var bmp = new Bitmap(W, H, PixelFormat.Format32bppArgb);
        using (var g = Graphics.FromImage(bmp))
        {
            g.SmoothingMode = SmoothingMode.AntiAlias;
            g.Clear(Dark);
            using (var b = new LinearGradientBrush(new Rectangle(0, 0, W, H), Blue, Blue2, 20f)) { g.FillRectangle(b, 0, 0, W, 34); g.FillRectangle(b, 0, H - 34, W, 34); }
            Emblem(g, 512, 196, 5.4f, Color.FromArgb(3, 7, 14));
            Word(g, 512, 398, 92, Color.White, Color.FromArgb(3, 7, 14));
        }
        Cloth(bmp); return bmp;
    }
}
'@
New-Item -ItemType Directory -Force $OutDir | Out-Null
[FlagArt]::Make().Save((Join-Path (Resolve-Path $OutDir).Path 'sentinel_flag_co.png'))
