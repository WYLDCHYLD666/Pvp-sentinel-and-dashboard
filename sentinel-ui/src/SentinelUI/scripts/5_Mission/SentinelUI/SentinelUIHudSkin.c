// Client only: the dedicated server has no inventory/HUD GUI classes (it fails to compile them).
#ifndef SERVER
// Health / blood / water / food % under the status icons.
// Those four icons fade green (100%) through yellow to red (0%), like the stamina bar.
modded class IngameHud
{
    protected TextWidget m_SentinelUIHealthPct;
    protected TextWidget m_SentinelUIWaterPct;
    protected TextWidget m_SentinelUIFoodPct;
    protected TextWidget m_SentinelUIBloodPct;

    override void Init(Widget hud_panel_widget)
    {
        super.Init(hud_panel_widget);

        m_SentinelUIHealthPct = SentinelUIAddPct("IconHealth");
        m_SentinelUIWaterPct = SentinelUIAddPct("IconThirsty");
        m_SentinelUIFoodPct = SentinelUIAddPct("IconHungry");
        m_SentinelUIBloodPct = SentinelUIAddPct("IconBlood");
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
        SentinelUISetPct(m_SentinelUIHealthPct, "IconHealth", SentinelUIStatsSync.s_Health, show);
        SentinelUISetPct(m_SentinelUIWaterPct, "IconThirsty", SentinelUIStatsSync.s_Water, show);
        SentinelUISetPct(m_SentinelUIFoodPct, "IconHungry", SentinelUIStatsSync.s_Food, show);
        SentinelUISetPct(m_SentinelUIBloodPct, "IconBlood", SentinelUIStatsSync.s_Blood, show);
    }

    protected void SentinelUISetPct(TextWidget w, string iconName, int value, bool show)
    {
        if (!w)
        {
            return;
        }

        show = show && value >= 0;
        w.Show(show);
        w.SetText(value.ToString() + "%");

        // Set after super.Update every frame, so it wins over DayZ's own white/yellow/red level colours.
        Widget icon = w.GetParent().FindAnyWidget(iconName);
        if (show && icon)
        {
            icon.SetColor(SentinelUIStatsSync.PercentColor(value));
        }
    }
}
#endif
