// Top-of-screen restart countdown: minutes down to the last minute, then seconds, with a voice line per announcement.
class SentinelUIRestartOverlay
{
    protected Widget m_Root;
    protected TextWidget m_Value;
    protected TextWidget m_Unit;
    protected EffectSound m_Voice;
    protected int m_Sequence;
    protected int m_Shown = -1;

    bool Init()
    {
        if (!GetGame() || !GetGame().GetWorkspace())
        {
            return false;
        }

        m_Root = GetGame().GetWorkspace().CreateWidgets("SentinelUI/gui/layouts/sentinel_restart_warning.layout");

        if (!m_Root)
        {
            Print("[SentinelUI] failed to create restart warning layout");
            return false;
        }

        m_Value = TextWidget.Cast(m_Root.FindAnyWidget("SentinelUIRestartValue"));
        m_Unit = TextWidget.Cast(m_Root.FindAnyWidget("SentinelUIRestartUnit"));
        m_Root.Show(false);
        m_Sequence = SentinelUIRestartState.GetSequence();
        return true;
    }

    void Destroy()
    {
        StopVoice();

        if (m_Root)
        {
            m_Root.Unlink();
        }

        m_Root = null;
    }

    void Update()
    {
        if (!m_Root)
        {
            return;
        }

        int sequence = SentinelUIRestartState.GetSequence();

        if (sequence != m_Sequence)
        {
            m_Sequence = sequence;
            PlayVoice(SentinelUIRestartState.GetSeconds());
        }

        int remaining = 0;

        if (sequence > 0)
        {
            remaining = SentinelUIRestartState.GetRemainingSeconds();
        }

        if (remaining == m_Shown)
        {
            return;
        }

        // The last seconds are voiced locally: 7, 5, 3, then "restarting now" when the count runs out.
        if (remaining == 7 || remaining == 5 || remaining == 3)
        {
            PlaySoundSet("SentinelUI_Restart_" + remaining.ToString() + "s_SoundSet");
        }
        else if (remaining <= 0 && m_Shown >= 1)
        {
            PlaySoundSet("SentinelUI_Restart_now_SoundSet");
        }

        m_Shown = remaining;

        if (remaining <= 0)
        {
            m_Root.Show(false);
            return;
        }

        if (remaining > 60)
        {
            int minutes = (remaining + 59) / 60;
            m_Value.SetText(minutes.ToString());
            m_Unit.SetText("MINUTES");
        }
        else
        {
            m_Value.SetText(remaining.ToString());
            m_Unit.SetText("SECONDS");
        }

        m_Root.Show(true);
    }

    protected void PlayVoice(int seconds)
    {
        int step = SentinelUIRestartWarning.StepFor(seconds);

        // Late joiners get the banner silently; a line saying "4 minutes" at 3:20 left would be wrong.
        if (step == 0 || step - seconds > 2)
        {
            return;
        }

        PlaySoundSet("SentinelUI_Restart_" + step.ToString() + "_SoundSet");
    }

    protected void PlaySoundSet(string soundSet)
    {
        PlayerBase player = PlayerBase.Cast(GetGame().GetPlayer());

        if (!player || !GetGame().ConfigIsExisting("CfgSoundSets " + soundSet))
        {
            return;
        }

        StopVoice();
        m_Voice = SEffectManager.CreateSound(soundSet, player.GetPosition());

        if (m_Voice)
        {
            m_Voice.SoundPlay();
        }
    }

    protected void StopVoice()
    {
        if (m_Voice)
        {
            m_Voice.SoundStop();
            SEffectManager.DestroyEffect(m_Voice);
            m_Voice = null;
        }
    }
}
