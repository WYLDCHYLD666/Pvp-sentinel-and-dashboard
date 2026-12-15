// Sentinel inventory skin switch. The restyled layouts are always used (SentinelUIInventoryLayouts.c);
// this server setting only turns the quickbar colours and the status-icon % and colours on or off.
class SentinelUISkin
{
    static const string SKIN_ROOT = "SentinelUI/gui/layouts/inventory/";

    protected static bool s_Enabled = true;

    static void SetEnabled(bool on)
    {
        s_Enabled = on;
    }

    static bool IsEnabled()
    {
        return s_Enabled;
    }

    // Proves the layout redirect compiled in: the paths DayZ reads now point at our copies.
    static void SelfCheck()
    {
        int failures;
        #ifndef PLATFORM_CONSOLE
        if (WidgetLayoutName.RightAreaWide != SKIN_ROOT + "wide/right_area.layout") failures++;
        if (WidgetLayoutName.InventoryNarrow != SKIN_ROOT + "narrow/day_z_inventory_new.layout") failures++;
        if (WidgetLayoutName.ClosableHeader != SKIN_ROOT + "closable_header.layout") failures++;
        #endif
        Print("[SentinelUI] skin self-check failures=" + failures.ToString());
    }
}
