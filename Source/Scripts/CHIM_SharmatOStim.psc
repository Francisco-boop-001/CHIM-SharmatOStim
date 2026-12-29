Scriptname CHIM_SharmatOStim Hidden
{CHIM 4 Tier 2 ShARMAT/OStim global entry points (no AIAgent.esp / AIAgentFunctions dependency).
Referenced by plugin.json "load_script" and "actions.*.game.script".}

; ============================================================
; CHIM 4 LOAD HOOK
; ============================================================

Function OnChimGameLoaded() Global
    CHIM_API.ClearActorStateForAll("sharmat-ostim.in_scene")
    CHIM_SharmatOStimQuest q = Quest.GetQuest("CHIM_SharmatOStimQuest") as CHIM_SharmatOStimQuest
    If q != None
        q.OnGameLoadedReset()
    EndIf
EndFunction

; ============================================================
; CHIM 4 ACTION DISPATCHER (15-second real-time CompleteRequest deadline)
; Every branch calls CHIM_API.CompleteRequest exactly once.
; ============================================================

Function OnChimAction(String requestId, String asAction, Actor akActor, ObjectReference akTarget, Float value, String argsJson) Global
    If akActor == None
        CHIM_API.CompleteRequest(requestId, "failed", "missing acting actor")
        Return
    EndIf

    ; --- AgreeToGoTraining (strictly non-sexual FMR NG grown-child action) ---
    If asAction == "AgreeToGoTraining"
        String trainTrade = CHIM_API.GetArgString(argsJson, "trade")
        CHIM_SharmatOStimQuest qTrain = Quest.GetQuest("CHIM_SharmatOStimQuest") as CHIM_SharmatOStimQuest
        If qTrain != None
            qTrain.EmitModEvent("FMRNG_ChildAgreeTraining", akActor.GetDisplayName() + "|" + trainTrade, 0.0)
        EndIf
        If trainTrade != ""
            CHIM_API.CompleteRequest(requestId, "succeeded", "agreed to train: " + trainTrade)
        Else
            CHIM_API.CompleteRequest(requestId, "succeeded", "agreed to go training")
        EndIf
        Return
    EndIf

    If IsProtectedMinor(akActor)
        CHIM_API.CompleteRequest(requestId, "failed", "protected actor cannot perform this action")
        Return
    EndIf

    CHIM_SharmatOStimQuest q = Quest.GetQuest("CHIM_SharmatOStimQuest") as CHIM_SharmatOStimQuest

    ; --- SkoomaFx (internal background physical effects, v0.6.0 / Sap collapse v1.0.0) ---
    If asAction == "SkoomaFx"
        If q == None
            CHIM_API.CompleteRequest(requestId, "failed", "bridge quest unavailable")
            Return
        EndIf
        String skIdle = CHIM_API.GetArgString(argsJson, "idle")
        Float skSpeedDelta = CHIM_API.GetArgFloat(argsJson, "speed_delta", 0.0)
        Bool skReset = CHIM_API.GetArgBool(argsJson, "reset", False)
        Bool skCollapse = CHIM_API.GetArgBool(argsJson, "collapse", False)
        Bool skRouse = CHIM_API.GetArgBool(argsJson, "rouse", False)
        String skRes = q.ApplySkoomaFx(akActor, skIdle, skSpeedDelta, skReset, skCollapse, skRouse)
        CHIM_API.CompleteRequest(requestId, "succeeded", skRes)
        Return
    EndIf

    ; --- SyncExcitement (internal OSLAroused / OStim excitement sync, v1.0.0) ---
    If asAction == "SyncExcitement"
        If q == None
            CHIM_API.CompleteRequest(requestId, "failed", "bridge quest unavailable")
            Return
        EndIf
        Float excArousal = CHIM_API.GetArgFloat(argsJson, "arousal", 0.0)
        Float excMult = CHIM_API.GetArgFloat(argsJson, "multiplier", 1.0)
        String excRes = q.ApplyExcitementSync(akActor, excArousal, excMult)
        CHIM_API.CompleteRequest(requestId, "succeeded", excRes)
        Return
    EndIf

    ; --- Bound-role actions (v1.0.0) ---
    If asAction == "WorshipMaster"
        If OActor.GetThreadID(akActor) < 0 && !akActor.IsInCombat() && !CHIM_API.IsAnimationBusy(akActor)
            Debug.SendAnimationEvent(akActor, "IdlePrayCrouched")
        EndIf
        CHIM_API.CompleteRequest(requestId, "succeeded", "worshipping master")
        Return
    EndIf

    If asAction == "PoisonMasterFood"
        String poisonType = CHIM_API.GetArgString(argsJson, "poison_type")
        If q != None
            q.EmitModEvent("SHARMAT_ArmSlavePoison", akActor.GetDisplayName() + "@" + poisonType, 0.0)
        EndIf
        CHIM_API.CompleteRequest(requestId, "succeeded", "poison trap armed")
        Return
    EndIf

    ; --- Hotkey-scene explicit consent (v1.0.0) ---
    If asAction == "AcceptSex"
        Int consentTid = OActor.GetThreadID(akActor)
        If consentTid >= 0 && q != None
            q.MarkThreadConsented(consentTid)
            CHIM_API.CompleteRequest(requestId, "succeeded", "consented to active scene")
        Else
            CHIM_API.CompleteRequest(requestId, "succeeded", "accepted intimacy")
        EndIf
        Return
    EndIf

    ; --- StopScene ---
    If asAction == "StopScene"
        Int activeTid = OActor.GetThreadID(akActor)
        If activeTid >= 0
            OThread.Stop(activeTid)
            CHIM_API.CompleteRequest(requestId, "succeeded", "stopped thread " + activeTid)
        Else
            CHIM_API.CompleteRequest(requestId, "skipped", "actor not in active scene")
        EndIf
        Return
    EndIf

    ; --- ShiftPosition (in-scene direction) ---
    If asAction == "ShiftPosition"
        Int shiftTid = OActor.GetThreadID(akActor)
        If shiftTid < 0
            CHIM_API.CompleteRequest(requestId, "skipped", "actor not in active scene")
            Return
        EndIf
        String reqAct = CHIM_API.GetArgString(argsJson, "act")
        String reqTag = CHIM_API.GetArgString(argsJson, "scene_tag")
        Actor[] currentActors = OThread.GetActors(shiftTid)
        If currentActors.Length < 1
            CHIM_API.CompleteRequest(requestId, "failed", "could not read active thread actors")
            Return
        EndIf
        String newScene = PickSceneId(currentActors, reqAct, reqTag, IsChasteAffection(reqAct), OThread.GetFurnitureType(shiftTid))
        If newScene != ""
            OThread.NavigateTo(shiftTid, newScene)
            If q != None
                q.RegisterLaunchedThread(shiftTid, currentActors, newScene)
            EndIf
            CHIM_API.CompleteRequest(requestId, "succeeded", "shifted thread=" + shiftTid + " scene=" + newScene)
        Else
            CHIM_API.CompleteRequest(requestId, "failed", "no matching scene found")
        EndIf
        Return
    EndIf

    ; --- AdjustPace (in-scene speed control) ---
    If asAction == "AdjustPace"
        Int paceTid = OActor.GetThreadID(akActor)
        If paceTid < 0
            CHIM_API.CompleteRequest(requestId, "skipped", "actor not in active scene")
            Return
        EndIf
        String pace = CHIM_API.GetArgString(argsJson, "pace")
        Int curSpeed = OThread.GetSpeed(paceTid)
        If curSpeed < 0
            curSpeed = 1
        EndIf
        Int targetSpeed = curSpeed
        If pace == "faster" || pace == "intense"
            targetSpeed = curSpeed + 1
        ElseIf pace == "slower" || pace == "gentle"
            targetSpeed = curSpeed - 1
        EndIf
        If targetSpeed < 0
            targetSpeed = 0
        ElseIf targetSpeed > 4
            targetSpeed = 4
        EndIf
        OThread.SetSpeed(paceTid, targetSpeed)
        CHIM_API.CompleteRequest(requestId, "succeeded", "set speed=" + targetSpeed + " thread=" + paceTid)
        Return
    EndIf

    ; --- RemoveClothes / PutOnClothes ---
    If asAction == "RemoveClothes"
        If q == None
            CHIM_API.CompleteRequest(requestId, "failed", "bridge quest unavailable")
            Return
        EndIf
        Int removed = q.UndressActorTracked(akActor)
        If removed >= 0
            CHIM_API.CompleteRequest(requestId, "succeeded", "undressed " + removed + " items")
        Else
            CHIM_API.CompleteRequest(requestId, "failed", "undress tracking slots full")
        EndIf
        Return
    EndIf

    If asAction == "PutOnClothes"
        If q == None
            CHIM_API.CompleteRequest(requestId, "failed", "bridge quest unavailable")
            Return
        EndIf
        Int restored = q.RedressActorTracked(akActor)
        CHIM_API.CompleteRequest(requestId, "succeeded", "restored " + restored + " items")
        Return
    EndIf

    ; --- Verify OStim Standalone is loaded ---
    If Game.GetModByName("OStim.esp") == 255
        CHIM_API.CompleteRequest(requestId, "failed", "OStim.esp is not loaded")
        Return
    EndIf

    String actKey = ActKeyForAction(asAction)
    If actKey == ""
        CHIM_API.CompleteRequest(requestId, "skipped", "unknown action " + asAction)
        Return
    EndIf

    String sceneTag = CHIM_API.GetArgString(argsJson, "scene_tag")

    ; --- Solo scene (StartSelfMasturbation, v1.0.0) ---
    If asAction == "StartSelfMasturbation"
        Int soloTid = LaunchSoloOStim(akActor, sceneTag)
        If soloTid >= 0
            CHIM_API.CompleteRequest(requestId, "succeeded", "started solo thread=" + soloTid)
        Else
            CHIM_API.CompleteRequest(requestId, "failed", "OStim could not start solo scene")
        EndIf
        Return
    EndIf

    ; --- Resolve partner(s) ---
    String targetName = CHIM_API.GetArgString(argsJson, "target_name")
    If targetName == ""
        targetName = CHIM_API.GetArgString(argsJson, "target")
    EndIf
    Bool requireConfirm = CHIM_API.GetArgBool(argsJson, "require_confirm", False)

    Actor partner = akTarget as Actor
    If partner == None && targetName != ""
        partner = CHIM_API.FindNearbyActor(targetName, 1024.0)
    EndIf
    If partner == None
        If targetName != ""
            CHIM_API.CompleteRequest(requestId, "failed", "partner not found nearby")
            Return
        EndIf
        partner = Game.GetPlayer()
    EndIf

    If partner == None || partner == akActor || IsProtectedMinor(partner)
        CHIM_API.CompleteRequest(requestId, "failed", "invalid or protected partner")
        Return
    EndIf

    ; --- Threesome requires a distinct second partner ---
    Actor third = None
    If asAction == "StartThreesome"
        String secondName = CHIM_API.GetArgString(argsJson, "second_target")
        If secondName == ""
            CHIM_API.CompleteRequest(requestId, "failed", "missing second_target for threesome")
            Return
        EndIf
        third = CHIM_API.FindNearbyActor(secondName, 1024.0)
        If third == None || third == akActor || third == partner || IsProtectedMinor(third)
            CHIM_API.CompleteRequest(requestId, "failed", "invalid or unavailable second partner")
            Return
        EndIf
    EndIf

    ; --- Optional player confirmation (non-blocking so CompleteRequest beats 15s deadline) ---
    If requireConfirm && IsStartAction(asAction) && q != None
        If q.QueueConfirmedLaunch(akActor, partner, third, actKey, sceneTag)
            CHIM_API.CompleteRequest(requestId, "succeeded", "awaiting player confirmation")
        Else
            CHIM_API.CompleteRequest(requestId, "failed", "could not show confirmation prompt")
        EndIf
        Return
    EndIf

    ; --- Immediate OStim launch or in-thread shift ---
    Actor[] roster
    If third != None
        roster = new Actor[3]
        roster[0] = akActor
        roster[1] = partner
        roster[2] = third
    Else
        roster = new Actor[2]
        roster[0] = akActor
        roster[1] = partner
    EndIf

    Int threadId = LaunchOrShiftOStim(roster, actKey, sceneTag)
    If threadId >= 0
        CHIM_API.CompleteRequest(requestId, "succeeded", "started " + actKey + " thread=" + threadId)
    Else
        CHIM_API.CompleteRequest(requestId, "failed", "OStim could not start " + actKey)
    EndIf
EndFunction

; Called by CHIM_SharmatOStimQuest.OnChimConfirmed when the player allows a queued scene.
Int Function LaunchConfirmedScene(Actor a1, Actor a2, Actor a3, String actKey, String sceneTag) Global
    If a1 == None || a2 == None || IsProtectedMinor(a1) || IsProtectedMinor(a2)
        Return -1
    EndIf
    If a3 != None && IsProtectedMinor(a3)
        Return -1
    EndIf
    Actor[] roster
    If a3 != None
        roster = new Actor[3]
        roster[0] = a1
        roster[1] = a2
        roster[2] = a3
    Else
        roster = new Actor[2]
        roster[0] = a1
        roster[1] = a2
    EndIf
    Return LaunchOrShiftOStim(roster, actKey, sceneTag)
EndFunction

; ============================================================
; OSTIM LAUNCH / SHIFT HELPERS (modeled on AIAgentNSFWSceneEngine.psc)
; ============================================================

Int Function LaunchSoloOStim(Actor akActor, String sceneTag) Global
    If akActor == None || IsProtectedMinor(akActor)
        Return -1
    EndIf
    If OActor.GetThreadID(akActor) >= 0
        Return -1
    EndIf
    Actor[] solo = OActorUtil.ToArray(akActor)
    String sceneId = PickSceneId(solo, "masturbation", sceneTag, False, "")
    Int builderId = OThreadBuilder.Create(solo)
    If builderId < 0
        Return -1
    EndIf
    If sceneId != ""
        OThreadBuilder.SetStartingAnimation(builderId, sceneId)
    EndIf
    If akActor != Game.GetPlayer()
        OThreadBuilder.NoFurniture(builderId)
    EndIf
    Int tid = OThreadBuilder.Start(builderId)
    If tid >= 0
        CHIM_SharmatOStimQuest qSolo = Quest.GetQuest("CHIM_SharmatOStimQuest") as CHIM_SharmatOStimQuest
        If qSolo != None
            qSolo.RegisterLaunchedThread(tid, solo, sceneId)
        EndIf
    EndIf
    Return tid
EndFunction

Int Function LaunchOrShiftOStim(Actor[] roster, String actKey, String sceneTag) Global
    Bool chaste = IsChasteAffection(actKey)

    ; If 2-actor scene and both are already in the same live thread, warp/shift in-place.
    If roster.Length == 2
        Int t0 = OActor.GetThreadID(roster[0])
        Int t1 = OActor.GetThreadID(roster[1])
        If t0 >= 0 && t0 == t1
            Actor[] current = OThread.GetActors(t0)
            String shiftScene = PickSceneId(current, actKey, sceneTag, chaste, OThread.GetFurnitureType(t0))
            If shiftScene != ""
                OThread.WarpTo(t0, shiftScene, True)
                CHIM_SharmatOStimQuest qWarp = Quest.GetQuest("CHIM_SharmatOStimQuest") as CHIM_SharmatOStimQuest
                If qWarp != None
                    If current.Length < 1
                        current = roster
                    EndIf
                    qWarp.RegisterLaunchedThread(t0, current, shiftScene)
                EndIf
                Return t0
            EndIf
            Return -1
        EndIf
        If t0 >= 0 || t1 >= 0
            ; One actor is already in a different thread.
            Return -1
        EndIf
    EndIf

    ; Keep initiator order for chaste/service/vampire-bite acts; sort sexual scenes through OStim.
    Actor[] ordered = roster
    If !chaste && actKey != "massage" && actKey != "bloodfeed"
        ordered = OActorUtil.Sort(roster, OActorUtil.EmptyArray(), -1)
        If ordered.Length != roster.Length
            Return -1
        EndIf
    EndIf

    Bool npcOnly = (ordered.Find(Game.GetPlayer()) < 0)
    ObjectReference furnRef = None
    String sceneId = ""

    ; Avoid OStim NPC auto-furniture hard-fail bug: pick bed furniture + matching scene ourselves,
    ; or explicitly pass NoFurniture().
    If npcOnly && !chaste && actKey != "massage" && actKey != "bloodfeed"
        ObjectReference[] cands = OFurniture.FindFurniture(ordered.Length, ordered[0], 1000.0, 96.0)
        Int fi = 0
        While fi < cands.Length && furnRef == None
            ObjectReference cand = cands[fi]
            If cand != None
                String fType = OFurniture.GetFurnitureType(cand)
                If fType == "bed"
                    String fScene = PickSceneId(ordered, actKey, sceneTag, False, fType)
                    If fScene != ""
                        furnRef = cand
                        sceneId = fScene
                    EndIf
                EndIf
            EndIf
            fi += 1
        EndWhile
    EndIf

    If sceneId == ""
        sceneId = PickSceneId(ordered, actKey, sceneTag, chaste, "")
    EndIf

    ; Fail-closed for chaste affection acts so they never fall back to a random sexual scene.
    If chaste && sceneId == ""
        Return -1
    EndIf

    Int builderId = OThreadBuilder.Create(ordered)
    If builderId < 0
        Return -1
    EndIf

    If sceneId != ""
        OThreadBuilder.SetStartingAnimation(builderId, sceneId)
    EndIf

    If furnRef != None
        OThreadBuilder.SetFurniture(builderId, furnRef)
    ElseIf npcOnly
        OThreadBuilder.NoFurniture(builderId)
    EndIf

    Int tid = OThreadBuilder.Start(builderId)
    If tid >= 0
        CHIM_SharmatOStimQuest qStart = Quest.GetQuest("CHIM_SharmatOStimQuest") as CHIM_SharmatOStimQuest
        If qStart != None
            qStart.RegisterLaunchedThread(tid, ordered, sceneId)
        EndIf
    EndIf
    Return tid
EndFunction

String Function PickSceneId(Actor[] actors, String actKey, String sceneTag, Bool chaste, String furnitureType) Global
    Bool hasFurn = (furnitureType != "" && furnitureType != "none")
    String sceneId = ""

    If chaste && !hasFurn && actors.Length == 2
        Return ExactSceneForChasteAct(actKey)
    EndIf

    If sceneTag != ""
        If hasFurn
            sceneId = OLibrary.GetRandomFurnitureSceneWithAnySceneTagCSV(actors, furnitureType, sceneTag)
            If sceneId == ""
                sceneId = OLibrary.GetRandomFurnitureSceneWithAnyActionCSV(actors, furnitureType, sceneTag)
            EndIf
        Else
            sceneId = OLibrary.GetRandomSceneWithAnySceneTagCSV(actors, sceneTag)
            If sceneId == ""
                sceneId = OLibrary.GetRandomSceneWithAnyActionCSV(actors, sceneTag)
            EndIf
        EndIf
        If sceneId != ""
            Return sceneId
        EndIf
    EndIf

    String actionCsv = ActionCsvForAct(actKey)
    If actionCsv != ""
        If hasFurn
            sceneId = OLibrary.GetRandomFurnitureSceneWithAnyActionCSV(actors, furnitureType, actionCsv)
        Else
            sceneId = OLibrary.GetRandomSceneWithAnyActionCSV(actors, actionCsv)
        EndIf
        If sceneId != ""
            Return sceneId
        EndIf
    EndIf

    String tagCsv = TagCsvForAct(actKey)
    If tagCsv != ""
        If hasFurn
            sceneId = OLibrary.GetRandomFurnitureSceneWithAnySceneTagCSV(actors, furnitureType, tagCsv)
        Else
            sceneId = OLibrary.GetRandomSceneWithAnySceneTagCSV(actors, tagCsv)
        EndIf
        If sceneId != ""
            Return sceneId
        EndIf
    EndIf

    If chaste
        Return ""
    EndIf

    If hasFurn
        Return OLibrary.GetRandomFurnitureScene(actors, furnitureType)
    EndIf
    Return OLibrary.GetRandomScene(actors)
EndFunction

String Function ActKeyForAction(String asAction) Global
    If asAction == "StartSex"
        Return "vaginal"
    ElseIf asAction == "StartThreesome"
        Return "threesome"
    ElseIf asAction == "StartBlowJob"
        Return "oral"
    ElseIf asAction == "StartAnalSex"
        Return "anal"
    ElseIf asAction == "StartHandjob"
        Return "handjob"
    ElseIf asAction == "StartTitfuck"
        Return "boobjob"
    ElseIf asAction == "StartMassage"
        Return "massage"
    ElseIf asAction == "Kiss"
        Return "kiss"
    ElseIf asAction == "Hug"
        Return "hug"
    ElseIf asAction == "HoldHands"
        Return "holdhands"
    ElseIf asAction == "StartSelfMasturbation"
        Return "masturbation"
    ElseIf asAction == "DrinkBlood"
        Return "bloodfeed"
    EndIf
    Return ""
EndFunction

Bool Function IsStartAction(String asAction) Global
    Return asAction == "StartSex" || asAction == "StartThreesome" || asAction == "StartBlowJob" || asAction == "StartAnalSex" || asAction == "StartHandjob" || asAction == "StartTitfuck" || asAction == "StartMassage" || asAction == "DrinkBlood"
EndFunction

Bool Function IsChasteAffection(String actKey) Global
    Return actKey == "kiss" || actKey == "hug" || actKey == "holdhands"
EndFunction

String Function ExactSceneForChasteAct(String actKey) Global
    If actKey == "kiss"
        Return "OARE_StandingKiss"
    ElseIf actKey == "hug"
        Return "OARE_StandingHug"
    ElseIf actKey == "holdhands"
        Return "OARE_StandingHandHolding"
    EndIf
    Return ""
EndFunction

String Function ActionCsvForAct(String actKey) Global
    If actKey == "vaginal" || actKey == "threesome"
        Return "vaginalsex,vaginal,VaginalSex,Vaginal"
    ElseIf actKey == "anal"
        Return "analsex,anal,AnalSex,Anal"
    ElseIf actKey == "oral"
        Return "blowjob,cunnilingus,lickingpenis"
    ElseIf actKey == "handjob"
        Return "handjob"
    ElseIf actKey == "boobjob"
        Return "boobjob"
    ElseIf actKey == "masturbation"
        Return "malemasturbation,femalemasturbation"
    EndIf
    Return ""
EndFunction

String Function TagCsvForAct(String actKey) Global
    If actKey == "massage"
        Return "massage,foreplay,sensual"
    ElseIf actKey == "bloodfeed"
        Return "vampirebite,vampire,bite,neckkissing,feeding,devour"
    ElseIf actKey == "masturbation"
        Return "masturbation,solo"
    ElseIf actKey == "kiss"
        Return "kissing,frenchkissing"
    ElseIf actKey == "hug"
        Return "cuddling,hugging,embrace"
    ElseIf actKey == "holdhands"
        Return "holdinghands,handholding"
    EndIf
    Return ""
EndFunction

Bool Function IsProtectedMinor(Actor akActor) Global
    If akActor == None
        Return False
    EndIf
    If akActor.IsChild()
        Return True
    EndIf
    Return akActor.GetDisplayName() == "Runa Fair-Shield"
EndFunction
