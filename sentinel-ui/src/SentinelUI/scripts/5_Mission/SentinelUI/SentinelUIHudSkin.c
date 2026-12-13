// Client only: the dedicated server has no inventory/HUD GUI classes (it fails to compile them).
#ifndef SERVER
// Sentinel colours on the quickbar tiles (InventoryGrid cannot be modded from here, so via the HUD), and health / water / food % under the status icons.
// The status icons themselves keep DayZ's colours: white, yellow and red show how bad a stat is.
modded class IngameHud
{
    protected TextWidget m_SentinelUIHealthPct;
    protected TextWidget m_SentinelUIWaterPct;
    protected TextWidget m_SentinelUIFoodPct;
    protected bool m_SentinelUIQuickbarSkinned;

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
        if (show && !m_SentinelUIQuickbarSkinned)
        {
            m_SentinelUIQuickbarSkinned = SentinelUISkinQuickbar();
        }
        SentinelUISetPct(m_SentinelUIHealthPct, SentinelUIStatsSync.s_Health, show);
        SentinelUISetPct(m_SentinelUIWaterPct, SentinelUIStatsSync.s_Water, show);
        SentinelUISetPct(m_SentinelUIFoodPct, SentinelUIStatsSync.s_Food, show);
    }

    // Quickbar tiles are built a second after the HUD; colour them once they exist.
    // shortcut: done once per HUD; a server that turns the skin off sees vanilla tiles after relog.
    protected bool SentinelUISkinQuickbar()
    {
        if (!m_QuickbarWidget)
        {
            return false;
        }

        bool found;
        Widget child = m_QuickbarWidget.GetChildren();
        while (child)
        {
            if (child.GetName() == "GridBck")
            {
                found = true;
                child.SetColor(ARGB(120, 26, 5, 5));
                Widget label = child.FindAnyWidget("LabelTR");
                if (label)
                {
                    label.SetColor(ARGB(255, 255, 158, 20));
                }
            }
            child = child.GetSibling();
        }

        return found;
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
