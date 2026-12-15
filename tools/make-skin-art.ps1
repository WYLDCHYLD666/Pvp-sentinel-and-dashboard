<#
  Generates the Sentinel inventory skin artwork (our own, procedural) as PNGs, plus a preview.

    powershell -ExecutionPolicy Bypass -File tools\make-skin-art.ps1 [-OutDir sentinel-ui\art\skin] [-Seed 7]

  Outputs: panel_side.png (512x1024), panel_frame.png (512x1024, transparent middle), panel_hands.png (1024x512), header.png (512x64),
  logo.png (512x128), preview.png (1600x900 mock of the inventory).
  Same seed, same images. Convert to .paa with DayZ Tools' ImageToPAA before packing.
#>
param(
    [string]$OutDir = (Join-Path $PSScriptRoot '..\sentinel-ui\art\skin'),
    [int]$Seed = 7
)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing
New-Item -ItemType Directory -Force $OutDir | Out-Null
$OutDir = (Resolve-Path $OutDir).Path

Add-Type -ReferencedAssemblies System.Drawing -TypeDefinition @'
using System;
using System.Drawing;
using System.Drawing.Drawing2D;
using System.Drawing.Imaging;
using System.Drawing.Text;
using System.Runtime.InteropServices;

public static class SkinArt
{
    static Color Orange = Color.FromArgb(255, 158, 20);
    static Color Rust = Color.FromArgb(122, 58, 18);

    // Smooth value noise in [0,1].
    class Noise
    {
        float[] g; int n;
        public Noise(int seed, int size) { n = size; g = new float[n * n]; var r = new Random(seed); for (int i = 0; i < g.Length; i++) g[i] = (float)r.NextDouble(); }
        float L(float a, float b, float t) { t = t * t * (3 - 2 * t); return a + (b - a) * t; }
        public float At(float x, float y)
        {
            int x0 = (int)Math.Floor(x), y0 = (int)Math.Floor(y);
            float fx = x - x0, fy = y - y0;
            Func<int, int, float> v = (a, b) => g[((b % n + n) % n) * n + ((a % n + n) % n)];
            return L(L(v(x0, y0), v(x0 + 1, y0), fx), L(v(x0, y0 + 1), v(x0 + 1, y0 + 1), fx), fy);
        }
        public float Fbm(float x, float y, int oct) { float s = 0, a = 0.5f, f = 1; for (int i = 0; i < oct; i++) { s += a * At(x * f, y * f); a *= 0.5f; f *= 2; } return s; }
    }

    static int C(double v) { return v < 0 ? 0 : v > 255 ? 255 : (int)v; }

    // Weathered dark metal with stains and a dark vignette.
    public static Bitmap Metal(int w, int h, int seed)
    {
        var bmp = new Bitmap(w, h, PixelFormat.Format32bppArgb);
        var fine = new Noise(seed, 256); var blot = new Noise(seed + 1, 64); var drip = new Noise(seed + 2, 128);
        var data = bmp.LockBits(new Rectangle(0, 0, w, h), ImageLockMode.WriteOnly, PixelFormat.Format32bppArgb);
        var px = new byte[w * h * 4]; var rnd = new Random(seed + 3);
        for (int y = 0; y < h; y++) for (int x = 0; x < w; x++)
        {
            double n = fine.Fbm(x / 6f, y / 6f, 4);
            double b = blot.Fbm(x / 90f, y / 90f, 3);
            double d = drip.Fbm(x / 40f, y / 160f, 2); // vertical streaks
            double grain = rnd.NextDouble() * 10 - 5;
            double v = 40 + n * 26 + grain - Math.Max(0, b - 0.45) * 70 - Math.Max(0, d - 0.55) * 50;
            double ex = Math.Min(x, w - 1 - x) / (double)w, ey = Math.Min(y, h - 1 - y) / (double)h;
            double vig = Math.Min(1, Math.Min(ex, ey) * 9); v *= 0.72 + 0.28 * vig;
            double warm = Math.Max(0, b - 0.55) * 40; // faint rust bloom in stains
            int i = (y * w + x) * 4;
            px[i] = (byte)C(v - warm * 0.6); px[i + 1] = (byte)C(v + warm * 0.1); px[i + 2] = (byte)C(v + warm); px[i + 3] = 255;
        }
        Marshal.Copy(px, 0, data.Scan0, px.Length); bmp.UnlockBits(data);
        using (var gr = Graphics.FromImage(bmp))
        {
            gr.SmoothingMode = SmoothingMode.AntiAlias;
            for (int i = 0; i < w * h / 6000; i++) // scratches
            {
                float x = rnd.Next(w), y = rnd.Next(h), len = rnd.Next(8, 40); double a = rnd.NextDouble() * Math.PI;
                using (var p = new Pen(Color.FromArgb(rnd.Next(18, 45), 200, 200, 200), 1))
                    gr.DrawLine(p, x, y, x + (float)(Math.Cos(a) * len), y + (float)(Math.Sin(a) * len));
            }
        }
        return bmp;
    }

    static void Bolt(Graphics g, float x, float y, float r)
    {
        using (var b = new LinearGradientBrush(new RectangleF(x - r, y - r, 2 * r, 2 * r), Color.FromArgb(150, 150, 150), Color.FromArgb(40, 40, 40), 45f)) g.FillEllipse(b, x - r, y - r, 2 * r, 2 * r);
        using (var p = new Pen(Color.FromArgb(20, 20, 20), 1)) { g.DrawEllipse(p, x - r, y - r, 2 * r, 2 * r); g.DrawLine(p, x - r * 0.6f, y, x + r * 0.6f, y); }
    }

    static void Grille(Graphics g, RectangleF r)
    {
        using (var b = new SolidBrush(Color.FromArgb(28, 28, 28))) g.FillRectangle(b, r);
        for (float x = r.X + 3; x < r.Right - 2; x += 4)
        {
            using (var p = new Pen(Color.FromArgb(70, 70, 70), 1.5f)) g.DrawLine(p, x, r.Y + 2, x, r.Bottom - 2);
            using (var p = new Pen(Color.FromArgb(15, 15, 15), 1)) g.DrawLine(p, x + 1.5f, r.Y + 2, x + 1.5f, r.Bottom - 2);
        }
        using (var p = new Pen(Rust, 2)) g.DrawRectangle(p, r.X, r.Y, r.Width, r.Height);
    }

    // Rust frame, orange inner edge, orange corner brackets and bolts.
    static void Frame(Graphics g, int w, int h)
    {
        g.SmoothingMode = SmoothingMode.AntiAlias;
        using (var p = new Pen(Color.FromArgb(18, 12, 10), 8)) g.DrawRectangle(p, 4, 4, w - 8, h - 8);
        using (var p = new Pen(Rust, 3)) g.DrawRectangle(p, 6, 6, w - 12, h - 12);
        using (var p = new Pen(Color.FromArgb(160, Orange), 1)) g.DrawRectangle(p, 9, 9, w - 18, h - 18);
        float k = Math.Min(w, h) * 0.08f;
        using (var p = new Pen(Orange, 3))
        {
            g.DrawLines(p, new[] { new PointF(8, 8 + k), new PointF(8, 8), new PointF(8 + k, 8) });
            g.DrawLines(p, new[] { new PointF(w - 8 - k, 8), new PointF(w - 8, 8), new PointF(w - 8, 8 + k) });
            g.DrawLines(p, new[] { new PointF(8, h - 8 - k), new PointF(8, h - 8), new PointF(8 + k, h - 8) });
            g.DrawLines(p, new[] { new PointF(w - 8 - k, h - 8), new PointF(w - 8, h - 8), new PointF(w - 8, h - 8 - k) });
        }
        foreach (var pt in new[] { new PointF(20, 20), new PointF(w - 20, 20), new PointF(20, h - 20), new PointF(w - 20, h - 20) }) Bolt(g, pt.X, pt.Y, 5);
    }

    public static Bitmap PanelSide(int seed)
    {
        var bmp = Metal(512, 1024, seed);
        using (var g = Graphics.FromImage(bmp)) { Frame(g, 512, 1024); Grille(g, new RectangleF(40, 14, 170, 40)); Bolt(g, 222, 34, 4); }
        return bmp;
    }

    // Frame only, see-through middle: drawn over the inventory columns so scrolled items slide under the border.
    public static Bitmap PanelFrame()
    {
        var bmp = new Bitmap(512, 1024);
        using (var g = Graphics.FromImage(bmp)) Frame(g, 512, 1024);
        return bmp;
    }

    public static Bitmap PanelHands(int seed)
    {
        var bmp = Metal(1024, 512, seed + 10);
        using (var g = Graphics.FromImage(bmp))
        {
            Frame(g, 1024, 512);
            using (var p = new Pen(Color.FromArgb(90, 90, 90), 2)) for (float x = 60; x < 420; x += 18) { g.DrawLine(p, x, 18, x + 9, 6); g.DrawLine(p, x + 9, 6, x + 18, 18); } // wire mesh edge
        }
        return bmp;
    }

    // Ribbed header bar with an orange lead stripe.
    public static Bitmap Header(int seed)
    {
        var bmp = new Bitmap(512, 64, PixelFormat.Format32bppArgb); var rnd = new Random(seed + 20);
        using (var g = Graphics.FromImage(bmp))
        {
            g.SmoothingMode = SmoothingMode.AntiAlias;
            using (var b = new LinearGradientBrush(new Rectangle(0, 0, 512, 64), Color.FromArgb(70, 62, 56), Color.FromArgb(32, 28, 26), 90f)) g.FillRectangle(b, 0, 0, 512, 64);
            for (int y = 6; y < 60; y += 5)
            {
                using (var p = new Pen(Color.FromArgb(55, 255, 255, 255), 1)) g.DrawLine(p, 0, y, 512, y);
                using (var p = new Pen(Color.FromArgb(90, 0, 0, 0), 1)) g.DrawLine(p, 0, y + 2, 512, y + 2);
            }
            for (int i = 0; i < 40; i++) using (var b = new SolidBrush(Color.FromArgb(rnd.Next(20, 60), 140, 70, 25))) g.FillEllipse(b, rnd.Next(512), rnd.Next(64), rnd.Next(6, 30), rnd.Next(3, 10));
            using (var b = new SolidBrush(Color.FromArgb(255, 158, 20))) g.FillRectangle(b, 0, 0, 10, 64);
            using (var p = new Pen(Color.FromArgb(10, 8, 6), 3)) g.DrawRectangle(p, 1, 1, 510, 62);
            Bolt(g, 22, 32, 5); Bolt(g, 490, 32, 5);
        }
        return bmp;
    }

    // Sentinel shield (dashboard favicon shape) in orange with an S, then the SENTINEL wordmark.
    public static Bitmap Logo()
    {
        var bmp = new Bitmap(512, 128, PixelFormat.Format32bppArgb);
        using (var g = Graphics.FromImage(bmp))
        {
            g.SmoothingMode = SmoothingMode.AntiAlias; g.TextRenderingHint = TextRenderingHint.AntiAliasGridFit;
            float s = 2f, ox = 4, oy = 0;
            var path = new GraphicsPath();
            Func<float, float, PointF> P = (x, y) => new PointF(ox + x * s, oy + y * s);
            // M32 8 L51 16 V31 C51 43 43 52 32 56 C21 52 13 43 13 31 V16 Z
            path.AddLine(P(32, 8), P(51, 16)); path.AddLine(P(51, 16), P(51, 31));
            path.AddBezier(P(51, 31), P(51, 43), P(43, 52), P(32, 56));
            path.AddBezier(P(32, 56), P(21, 52), P(13, 43), P(13, 31));
            path.AddLine(P(13, 31), P(13, 16)); path.CloseFigure();
            using (var b = new LinearGradientBrush(new RectangleF(ox + 26, oy + 16, 76, 96), Color.FromArgb(255, 190, 80), Color.FromArgb(230, 100, 0), 60f)) g.FillPath(b, path);
            using (var p = new Pen(Color.FromArgb(60, 20, 0), 3)) g.DrawPath(p, path);
            var sf = new StringFormat { Alignment = StringAlignment.Center, LineAlignment = StringAlignment.Center };
            using (var f = new Font("Arial", 46, FontStyle.Bold, GraphicsUnit.Pixel)) g.DrawString("S", f, Brushes.White, new RectangleF(ox + 26, oy + 24, 76, 72), sf);
            using (var f = new Font("Impact", 72, FontStyle.Regular, GraphicsUnit.Pixel))
            {
                var tp = new GraphicsPath(); tp.AddString("SENTINEL", f.FontFamily, (int)FontStyle.Regular, 72, new PointF(124, 18), StringFormat.GenericDefault);
                using (var p = new Pen(Color.FromArgb(40, 10, 0), 6) { LineJoin = LineJoin.Round }) g.DrawPath(p, tp);
                using (var b = new LinearGradientBrush(new Rectangle(0, 18, 512, 80), Color.FromArgb(255, 200, 90), Color.FromArgb(255, 140, 10), 90f)) g.FillPath(b, tp);
            }
        }
        return bmp;
    }

    // Mock of the whole inventory screen so the look can be judged before it goes in game.
    public static Bitmap Preview(Bitmap side, Bitmap hands, Bitmap header, Bitmap logo)
    {
        var bmp = new Bitmap(1600, 900, PixelFormat.Format32bppArgb);
        using (var g = Graphics.FromImage(bmp))
        {
            g.SmoothingMode = SmoothingMode.AntiAlias; g.InterpolationMode = InterpolationMode.HighQualityBicubic;
            using (var b = new LinearGradientBrush(new Rectangle(0, 0, 1600, 900), Color.FromArgb(60, 66, 70), Color.FromArgb(20, 22, 24), 90f)) g.FillRectangle(b, 0, 0, 1600, 900);
            var left = new Rectangle(40, 40, 470, 820); var right = new Rectangle(1090, 40, 470, 820); var hnd = new Rectangle(560, 600, 480, 260);
            g.DrawImage(side, left); g.DrawImage(side, right); g.DrawImage(hands, hnd);
            g.DrawImage(logo, new Rectangle(1290, 46, 256, 64));
            Action<Rectangle, int, string> section = (area, y, title) =>
            {
                g.DrawImage(header, new Rectangle(area.X + 18, y, area.Width - 36, 30));
                using (var f = new Font("Arial", 15, FontStyle.Bold, GraphicsUnit.Pixel)) g.DrawString(title, f, Brushes.White, area.X + 40, y + 6);
                for (int r = 0; r < 3; r++) for (int c = 0; c < 8; c++)
                {
                    var cell = new Rectangle(area.X + 30 + c * 52, y + 40 + r * 52, 48, 48);
                    using (var b = new SolidBrush(Color.FromArgb(30, 255, 158, 20))) g.FillRectangle(b, cell);
                    using (var p = new Pen(Color.FromArgb(70, 255, 158, 20), 1)) g.DrawRectangle(p, cell);
                }
            };
            section(left, 110, "VICINITY"); section(left, 330, "WOODEN CRATE"); section(left, 550, "CAR TRUNK");
            section(right, 130, "PLATE CARRIER"); section(right, 350, "ASSAULT BACKPACK"); section(right, 570, "HUNTER PANTS");
            g.DrawImage(header, new Rectangle(578, 618, 444, 30));
            using (var f = new Font("Arial", 15, FontStyle.Bold, GraphicsUnit.Pixel)) g.DrawString("HANDS", f, Brushes.White, 600, 624);
            using (var f = new Font("Arial", 13, FontStyle.Italic, GraphicsUnit.Pixel)) g.DrawString("Preview mock - slot contents and sizes are illustrative", f, new SolidBrush(Color.FromArgb(150, 255, 255, 255)), 560, 40);
        }
        return bmp;
    }
}
'@

$side = [SkinArt]::PanelSide($Seed); $hands = [SkinArt]::PanelHands($Seed); $header = [SkinArt]::Header($Seed); $logo = [SkinArt]::Logo()
$side.Save((Join-Path $OutDir 'panel_side.png')); [SkinArt]::PanelFrame().Save((Join-Path $OutDir 'panel_frame.png')); $hands.Save((Join-Path $OutDir 'panel_hands.png'))
$header.Save((Join-Path $OutDir 'header.png')); $logo.Save((Join-Path $OutDir 'logo.png'))
$preview = [SkinArt]::Preview($side, $hands, $header, $logo); $preview.Save((Join-Path $OutDir 'preview.png'))
Get-ChildItem $OutDir -Filter *.png | ForEach-Object { "{0} {1}" -f $_.Name, $_.Length }
