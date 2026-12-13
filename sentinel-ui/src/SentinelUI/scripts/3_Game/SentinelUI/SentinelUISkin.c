// Sentinel inventory skin: picks our restyled copy of a DayZ inventory layout, or the vanilla one.
// The vanilla path wins whenever the skin is off, the file isn't one we ship, or a copy failed to load.
class SentinelUISkin
{
    static const string VANILLA_ROOT = "gui/layouts/inventory_new/";
    static const string SKIN_ROOT = "SentinelUI/gui/layouts/inventory/";

    // Paths under VANILLA_ROOT that SentinelUI ships a restyled copy of.
    static ref TStringArray SKINNED = new TStringArray();

    protected static bool s_Enabled = true;
    protected static bool s_Loadable = true;

    static void SetEnabled(bool on)
    {
        s_Enabled = on;
    }

    static bool IsEnabled()
    {
        return s_Enabled;
    }

    static void SetLoadable(bool ok)
    {
        s_Loadable = ok;
    }

    static string Map(string vanillaPath)
    {
        if (!s_Enabled || !s_Loadable || vanillaPath.IndexOf(VANILLA_ROOT) != 0)
        {
            return vanillaPath;
        }

        string rest = vanillaPath.Substring(VANILLA_ROOT.Length(), vanillaPath.Length() - VANILLA_ROOT.Length());
        if (SKINNED.Find(rest) == -1)
        {
            return vanillaPath;
        }

        return SKIN_ROOT + rest;
    }

    static void SelfCheck()
    {
        TStringArray saved = SKINNED;
        bool savedEnabled = s_Enabled;
        bool savedLoadable = s_Loadable;
        SKINNED = new TStringArray();
        SKINNED.Insert("wide/left_area.layout");
        s_Enabled = true;
        s_Loadable = true;

        string left = "gui/layouts/inventory_new/wide/left_area.layout";
        int failures;

        if (Map(left) != "SentinelUI/gui/layouts/inventory/wide/left_area.layout") failures++;
        if (Map("gui/layouts/inventory_new/wide/right_area.layout") != "gui/layouts/inventory_new/wide/right_area.layout") failures++;
        if (Map("gui/layouts/day_z_hud.layout") != "gui/layouts/day_z_hud.layout") failures++;
        if (Map("") != "") failures++;

        SetEnabled(false);
        if (Map(left) != left) failures++;
        SetEnabled(true);

        SetLoadable(false);
        if (Map(left) != left) failures++;
        SetLoadable(true);

        SKINNED = saved;
        s_Enabled = savedEnabled;
        s_Loadable = savedLoadable;

        Print("[SentinelUI] skin self-check failures=" + failures.ToString());
    }
}
