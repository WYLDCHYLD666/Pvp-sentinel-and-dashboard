// The first-login rules window. Text comes from the server (SentinelUIWelcome).
class SentinelUIWelcomeMenu extends UIScriptedMenu
{
    protected string m_Text;
    protected ButtonWidget m_Close;

    void SetText(string text)
    {
        m_Text = text;
    }

    override Widget Init()
    {
        layoutRoot = GetGame().GetWorkspace().CreateWidgets("SentinelUI/gui/layouts/sentinel_welcome.layout");
        MultilineTextWidget body = MultilineTextWidget.Cast(layoutRoot.FindAnyWidget("SentinelUIWelcomeBody"));
        if (body)
        {
            body.SetText(m_Text);
        }

        m_Close = ButtonWidget.Cast(layoutRoot.FindAnyWidget("SentinelUIWelcomeClose"));
        return layoutRoot;
    }

    override bool OnClick(Widget w, int x, int y, int button)
    {
        if (w == m_Close)
        {
            Close();
            return true;
        }

        return super.OnClick(w, x, y, button);
    }

    override void Update(float timeslice)
    {
        super.Update(timeslice);
        if (GetUApi().GetInputByID(UAUIBack).LocalPress())
        {
            Close();
        }
    }

    override void OnShow()
    {
        super.OnShow();
        GetGame().GetMission().PlayerControlDisable(INPUT_EXCLUDE_ALL);
        GetGame().GetUIManager().ShowUICursor(true);
        GetGame().GetInput().ChangeGameFocus(1);
    }

    override void OnHide()
    {
        super.OnHide();
        GetGame().GetMission().PlayerControlEnable(false);
        GetGame().GetUIManager().ShowUICursor(false);
        GetGame().GetInput().ResetGameFocus();
    }
}
