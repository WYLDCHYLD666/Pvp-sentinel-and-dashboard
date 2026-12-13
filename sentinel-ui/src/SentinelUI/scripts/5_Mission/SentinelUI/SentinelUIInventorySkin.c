// Client only: the dedicated server has no inventory/HUD GUI classes (it fails to compile them).
#ifndef SERVER
// Every DayZ 1.30 inventory class that picks its own layout passes it through SentinelUISkin.Map.
// A class added by a later DayZ update stays vanilla until it is added here.

modded class ActionInfoGridBase
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class AttachmentCategoriesSlotsContainer
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class AttachmentsGroupContainer
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class CargoContainer
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class CargoContainerRow
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class ClosableContainer
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class ClosableHeader
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class CollapsibleContainer
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class CollapsibleHeader
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class Container
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class GenericIconBase
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class HandsArea
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class HandsContainer
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class HandsHeader
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class HandsPreview
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class Icon
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class Inventory
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class LeftArea
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class RightArea
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class SlotsContainer
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class SlotsIconBase
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class TargetActionInfoPanelBase
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class VicinitySlotsContainer
{
    override void SetLayoutName()
    {
        super.SetLayoutName();
        m_LayoutName = SentinelUISkin.Map(m_LayoutName);
    }
}

modded class MissionGameplay
{
    override void OnInit()
    {
        super.OnInit();
        SentinelUISkin.CheckLoadable();
    }
}
#endif
