// Client only: the dedicated server has no inventory/HUD GUI classes (it fails to compile them).
#ifndef SERVER
// Sentinel colours on the quickbar tiles, and health / water / food % under the status icons.
// The status icons themselves keep DayZ's colours: white, yellow and red show how bad a stat is.
modded class InventoryGrid
{
    override void GenerateQuickBarBackgroundTiles(int count)
    {
        super.GenerateQuickBarBackgroundTiles(count);

        // shortcut: tiles are built once per HUD, usually before the server's skin setting arrives; a server that turns the skin off sees vanilla tiles after the next relog.
        if (!SentinelUISkin.IsEnabled())
        {
            return;
        }

        for (int i = 0; i < m_BackgroundWidgets.Count(); i++)
        {
            Widget tile = m_BackgroundWidgets.GetElement(i);
            tile.SetColor(ARGB(120, 26, 5, 5));
            Widget label = tile.FindAnyWidget("LabelTR");
            if (label)
            {
                label.SetColor(ARGB(255, 255, 158, 20));
            }
        }
    }
}

modded class IngameHud
{
    protected TextWidget m_SentinelUIHealthPct;
    protected TextWidget m_SentinelUIWaterPct;
    protected TextWidget m_SentinelUIFoodPct;

    override void Init(Widget hud_panel_widget)
    {
        super.Init(hud_panel_widget);

        m_SentinelUIHealthPct = SentinelUIAddPct("IconHealth");
        m_SentinelUIWaterPct = SentinelUIAddPct("IconThirsty");
        m_SentinelUIFoodPct = SentinelUIAddPct("IconHungry");
    }

    protected TextWidget SentinelUIAddPct(string iconName)
    {
        if (!m_Notifiers)
        {
            return null;
        }

        Widget icon = m_Notifiers.FindAnyWidget(iconName);
        if (!icon || !icon.GetParent())
        {
            return null;
        }

        return TextWidget.Cast(GetGame().GetWorkspace().CreateWidgets("SentinelUI/gui/layouts/sentinel_stat_pct.layout", icon.GetParent()));
    }

    override void Update(float timeslice)
    {
        super.Update(timeslice);

        bool show = SentinelUISkin.IsEnabled();
        SentinelUISetPct(m_SentinelUIHealthPct, SentinelUIStatsSync.s_Health, show);
        SentinelUISetPct(m_SentinelUIWaterPct, SentinelUIStatsSync.s_Water, show);
        SentinelUISetPct(m_SentinelUIFoodPct, SentinelUIStatsSync.s_Food, show);
    }

    protected void SentinelUISetPct(TextWidget w, int value, bool show)
    {
        if (!w)
        {
            return;
        }

        w.Show(show && value >= 0);
        w.SetText(value.ToString() + "%");
    }
}
#endif
