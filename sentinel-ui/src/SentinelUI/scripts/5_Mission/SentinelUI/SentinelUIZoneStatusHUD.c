class SentinelUIZoneStatusHUD
{
    protected Widget m_Root;
    protected Widget m_Panel;
    protected ImageWidget m_Icon;
    protected TextWidget m_Status;
    protected TextWidget m_Zone;
    // Frames left to re-measure: text size is not always ready on the frame SetText runs.
    protected int m_FitFrames;

    // Layout values from sentinel_zone_status.layout, as fractions of the base card.
    static const float CARD_WIDTH = 0.165;
    static const float CARD_TOP = 0.81;
    static const float CARD_HEIGHT = 0.078;
    static const float TEXT_LEFT = 0.31;
    static const float TEXT_RIGHT_PAD = 0.04;
    static const float CARD_MAX_SCREEN = 0.6;

    bool Init()
    {
        if (!GetGame() || !GetGame().GetWorkspace())
        {
            return false;
        }

        m_Root = GetGame().GetWorkspace().CreateWidgets("SentinelUI/gui/layouts/sentinel_zone_status.layout");

        if (!m_Root)
        {
            Print("[SentinelUI] failed to create zone status layout");
            return false;
        }

        m_Panel = m_Root.FindAnyWidget("SentinelUIZoneStatusPanel");
        m_Icon = ImageWidget.Cast(m_Root.FindAnyWidget("SentinelUIZoneStatusIcon"));
        m_Status = TextWidget.Cast(m_Root.FindAnyWidget("SentinelUIZoneStatusLabel"));
        m_Zone = TextWidget.Cast(m_Root.FindAnyWidget("SentinelUIZoneStatusZone"));

        if (m_Icon)
        {
            m_Icon.LoadImageFile(0, "SentinelUI/gui/icons/safe_ca.paa");
            m_Icon.LoadImageFile(1, "SentinelUI/gui/icons/pvp_ca.paa");
            m_Icon.LoadImageFile(2, "SentinelUI/gui/icons/purge_ca.paa");
            m_Icon.LoadImageFile(3, "SentinelUI/gui/icons/trader_ca.paa");
            m_Icon.LoadImageFile(4, "SentinelUI/gui/icons/admin_ca.paa");
            m_Icon.LoadImageFile(5, "SentinelUI/gui/icons/event_ca.paa");
            m_Icon.LoadImageFile(6, "SentinelUI/gui/icons/radiation_ca.paa");
            m_Icon.LoadImageFile(7, "SentinelUI/gui/icons/raid_ca.paa");
        }

        SetStatus("safe", "", false);
        m_Root.Show(true);
        return true;
    }

    void Destroy()
    {
        if (m_Root)
        {
            m_Root.Unlink();
        }

        m_Root = null;
        m_Panel = null;
        m_Icon = null;
        m_Status = null;
        m_Zone = null;
    }

    void SetStatus(string zoneType, string zoneName, bool purgeActive)
    {
        // Admin and trader zones stay protected during the Purge, so show them instead of PURGE.
        if (purgeActive && zoneType != "admin" && zoneType != "trader")
        {
            if (m_Panel)
            {
                m_Panel.SetColor(ARGB(235, 66, 3, 7));
            }

            if (m_Icon)
            {
                m_Icon.SetImage(2);
            }

            if (m_Status)
            {
                m_Status.SetText("PURGE");
                m_Status.SetColor(ARGB(255, 255, 55, 55));
            }

            if (m_Zone)
            {
                m_Zone.SetText("MAP-WIDE PVP");
            }
        }
        else if (zoneType == "pvp")
        {
            if (m_Panel)
            {
                m_Panel.SetColor(ARGB(230, 74, 13, 20));
            }

            if (m_Icon)
            {
                m_Icon.SetImage(1);
            }

            if (m_Status)
            {
                m_Status.SetText("PVP");
                m_Status.SetColor(ARGB(255, 255, 82, 82));
            }

            if (m_Zone)
            {
                if (zoneName == "")
                {
                    m_Zone.SetText("PVP ZONE");
                }
                else
                {
                    m_Zone.SetText(zoneName);
                }
            }
        }
        else if (zoneType == "trader")
        {
            if (m_Panel)
            {
                m_Panel.SetColor(ARGB(230, 58, 47, 8));
            }

            if (m_Icon)
            {
                m_Icon.SetImage(3);
            }

            if (m_Status)
            {
                m_Status.SetText("TRADER");
                m_Status.SetColor(ARGB(255, 244, 211, 94));
            }

            if (m_Zone)
            {
                m_Zone.SetText("TRADER ZONE");

                if (zoneName != "")
                {
                    m_Zone.SetText(zoneName);
                }
            }
        }
        else if (zoneType == "admin")
        {
            if (m_Panel)
            {
                m_Panel.SetColor(ARGB(230, 61, 17, 58));
            }

            if (m_Icon)
            {
                m_Icon.SetImage(4);
            }

            if (m_Status)
            {
                m_Status.SetText("ADMIN");
                m_Status.SetColor(ARGB(255, 242, 140, 255));
            }

            if (m_Zone)
            {
                m_Zone.SetText("ADMIN ZONE");

                if (zoneName != "")
                {
                    m_Zone.SetText(zoneName);
                }
            }
        }
        else if (zoneType == "event")
        {
            if (m_Panel)
            {
                m_Panel.SetColor(ARGB(230, 31, 24, 51));
            }

            if (m_Icon)
            {
                m_Icon.SetImage(5);
            }

            if (m_Status)
            {
                m_Status.SetText("EVENT");
                m_Status.SetColor(ARGB(255, 156, 123, 255));
            }

            if (m_Zone)
            {
                m_Zone.SetText("EVENT ZONE");

                if (zoneName != "")
                {
                    m_Zone.SetText(zoneName);
                }
            }
        }
        else if (zoneType == "radiation")
        {
            if (m_Panel)
            {
                m_Panel.SetColor(ARGB(230, 28, 45, 16));
            }

            if (m_Icon)
            {
                m_Icon.SetImage(6);
            }

            if (m_Status)
            {
                m_Status.SetText("RADIATION");
                m_Status.SetColor(ARGB(255, 139, 224, 78));
            }

            if (m_Zone)
            {
                m_Zone.SetText("RADIATION ZONE");

                if (zoneName != "")
                {
                    m_Zone.SetText(zoneName);
                }
            }
        }
        else if (zoneType == "raid")
        {
            if (m_Panel)
            {
                m_Panel.SetColor(ARGB(230, 51, 36, 19));
            }

            if (m_Icon)
            {
                m_Icon.SetImage(7);
            }

            if (m_Status)
            {
                m_Status.SetText("RAID");
                m_Status.SetColor(ARGB(255, 255, 180, 93));
            }

            if (m_Zone)
            {
                m_Zone.SetText("RAID ZONE");

                if (zoneName != "")
                {
                    m_Zone.SetText(zoneName);
                }
            }
        }
        else
        {
            if (m_Panel)
            {
                m_Panel.SetColor(ARGB(230, 6, 46, 26));
            }

            if (m_Icon)
            {
                m_Icon.SetImage(0);
            }

            if (m_Status)
            {
                m_Status.SetText("SAFE");
                m_Status.SetColor(ARGB(255, 87, 242, 135));
            }

            if (m_Zone)
            {
                m_Zone.SetText("SAFE ZONE");
            }
        }

        m_FitFrames = 3;
    }

    void Update()
    {
        if (m_FitFrames <= 0)
        {
            return;
        }
        m_FitFrames--;
        FitToText();
    }

    // Widen the card so long zone names from Zone Designer are not cut off; never narrower than the original card.
    protected void FitToText()
    {
        if (!m_Panel || !m_Status || !m_Zone)
        {
            return;
        }

        int screenW, screenH;
        GetScreenSize(screenW, screenH);
        if (screenW <= 0)
        {
            return;
        }

        int zoneW, zoneH, statusW, statusH;
        m_Zone.GetTextSize(zoneW, zoneH);
        m_Status.GetTextSize(statusW, statusH);
        int textW = zoneW;
        if (statusW > textW)
        {
            textW = statusW;
        }
        if (textW <= 0)
        {
            return;
        }

        float baseW = CARD_WIDTH * screenW;
        float cardW = baseW * TEXT_LEFT + textW + baseW * TEXT_RIGHT_PAD;
        cardW = Math.Max(baseW, Math.Min(cardW, CARD_MAX_SCREEN * screenW));
        float cardFrac = cardW / screenW;
        m_Panel.SetPos((1.0 - cardFrac) / 2.0, CARD_TOP);
        m_Panel.SetSize(cardFrac, CARD_HEIGHT);

        // Children are sized relative to the card; keep the icon and text margin the same size in pixels.
        float k = baseW / cardW;
        float textFrac = 1.0 - (TEXT_LEFT + TEXT_RIGHT_PAD) * k;
        if (m_Icon)
        {
            m_Icon.SetPos(0.035 * k, 0.14);
            m_Icon.SetSize(0.25 * k, 0.72);
        }
        m_Status.SetPos(TEXT_LEFT * k, 0.10);
        m_Status.SetSize(textFrac, 0.47);
        m_Zone.SetPos(TEXT_LEFT * k, 0.54);
        m_Zone.SetSize(textFrac, 0.27);
    }
}

modded class MissionGameplay
{
    protected ref SentinelUIZoneStatusHUD m_SentinelUIZoneStatusHUD;
    protected ref SentinelUIPurgeOverlay m_SentinelUIPurgeOverlay;
    protected ref SentinelUIPunishmentOverlay m_SentinelUIPunishmentOverlay;
    protected ref SentinelUIRestartOverlay m_SentinelUIRestartOverlay;
    protected ref SentinelUIWelcomeMenu m_SentinelUIWelcomeMenu;
    protected int m_SentinelUIZoneSequence = -1;
    protected int m_SentinelUIPurgeSequence = -1;
    protected int m_SentinelUIPunishmentSequence = -1;

    override void OnUpdate(float timeslice)
    {
        super.OnUpdate(timeslice);

        if (!GetGame() || !GetGame().IsClient())
        {
            return;
        }

        Man player = GetGame().GetPlayer();

        if (!player || !player.GetIdentity())
        {
            return;
        }

        if (!m_SentinelUIZoneStatusHUD)
        {
            m_SentinelUIZoneStatusHUD = new SentinelUIZoneStatusHUD();

            if (!m_SentinelUIZoneStatusHUD.Init())
            {
                m_SentinelUIZoneStatusHUD = null;
                return;
            }

            m_SentinelUIZoneSequence = SentinelUIZoneState.GetSequence();
            m_SentinelUIZoneStatusHUD.SetStatus(SentinelUIZoneState.GetZoneType(), SentinelUIZoneState.GetZoneName(), SentinelUIPurgeState.IsActive());

            m_SentinelUIPurgeOverlay = new SentinelUIPurgeOverlay();

            if (!m_SentinelUIPurgeOverlay.Init())
            {
                m_SentinelUIPurgeOverlay = null;
            }

            m_SentinelUIPunishmentOverlay = new SentinelUIPunishmentOverlay();
            if (!m_SentinelUIPunishmentOverlay.Init())
            {
                m_SentinelUIPunishmentOverlay = null;
            }

            m_SentinelUIRestartOverlay = new SentinelUIRestartOverlay();
            if (!m_SentinelUIRestartOverlay.Init())
            {
                m_SentinelUIRestartOverlay = null;
            }

            SentinelUIMapZoneStore.RequestFromServer();
            SentinelUIPurgeState.RequestFromServer();
            Print("[SentinelUI] zone status HUD ready");
        }

        int sequence = SentinelUIZoneState.GetSequence();

        if (sequence != m_SentinelUIZoneSequence)
        {
            m_SentinelUIZoneSequence = sequence;
            m_SentinelUIZoneStatusHUD.SetStatus(SentinelUIZoneState.GetZoneType(), SentinelUIZoneState.GetZoneName(), SentinelUIPurgeState.IsActive());
        }

        int purgeSequence = SentinelUIPurgeState.GetSequence();

        if (purgeSequence != m_SentinelUIPurgeSequence)
        {
            m_SentinelUIPurgeSequence = purgeSequence;
            m_SentinelUIZoneStatusHUD.SetStatus(SentinelUIZoneState.GetZoneType(), SentinelUIZoneState.GetZoneName(), SentinelUIPurgeState.IsActive());

            if (m_SentinelUIPurgeOverlay)
            {
                m_SentinelUIPurgeOverlay.ApplyState(SentinelUIPurgeState.GetLastKind(), SentinelUIPurgeState.GetCountdownSeconds(), SentinelUIPurgeState.GetEventName());
            }
        }

        m_SentinelUIZoneStatusHUD.Update();

        if (m_SentinelUIPurgeOverlay)
        {
            m_SentinelUIPurgeOverlay.Update(timeslice);
        }

        int punishmentSequence = SentinelUIPunishmentState.GetSequence();
        if (punishmentSequence != m_SentinelUIPunishmentSequence)
        {
            m_SentinelUIPunishmentSequence = punishmentSequence;
            if (m_SentinelUIPunishmentOverlay && SentinelUIPunishmentState.GetWarningCount() > 0)
            {
                m_SentinelUIPunishmentOverlay.ShowWarning(SentinelUIPunishmentState.GetWarningCount(), SentinelUIPunishmentState.GetMessage());
            }
        }

        if (m_SentinelUIPunishmentOverlay)
        {
            m_SentinelUIPunishmentOverlay.Update(timeslice);
        }

        if (m_SentinelUIRestartOverlay)
        {
            m_SentinelUIRestartOverlay.Update();
        }

        // Wait until no other menu (inventory, map) is open, so the rules are not hidden behind it.
        if (SentinelUIWelcomeState.HasPending() && !GetGame().GetUIManager().GetMenu())
        {
            m_SentinelUIWelcomeMenu = new SentinelUIWelcomeMenu();
            m_SentinelUIWelcomeMenu.SetText(SentinelUIWelcomeState.Take());
            GetGame().GetUIManager().ShowScriptedMenu(m_SentinelUIWelcomeMenu, null);
        }
    }

    override void OnMissionFinish()
    {
        if (m_SentinelUIZoneStatusHUD)
        {
            m_SentinelUIZoneStatusHUD.Destroy();
            m_SentinelUIZoneStatusHUD = null;
        }

        if (m_SentinelUIPurgeOverlay)
        {
            m_SentinelUIPurgeOverlay.Destroy();
            m_SentinelUIPurgeOverlay = null;
        }

        if (m_SentinelUIPunishmentOverlay)
        {
            m_SentinelUIPunishmentOverlay.Destroy();
            m_SentinelUIPunishmentOverlay = null;
        }

        if (m_SentinelUIRestartOverlay)
        {
            m_SentinelUIRestartOverlay.Destroy();
            m_SentinelUIRestartOverlay = null;
        }

        m_SentinelUIWelcomeMenu = null;
        m_SentinelUIZoneSequence = -1;
        m_SentinelUIPurgeSequence = -1;
        m_SentinelUIPunishmentSequence = -1;
        SentinelUIMapZoneStore.Reset();
        SentinelUIPurgeState.Reset();
        SentinelUIPunishmentState.Reset();
        SentinelUIRestartState.Reset();
        super.OnMissionFinish();
    }
}
