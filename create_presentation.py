from pptx import Presentation
from pptx.util import Inches, Pt
from pptx.dml.color import RGBColor
from pptx.enum.text import PP_ALIGN, MSO_ANCHOR
from pptx.enum.shapes import MSO_SHAPE
from pptx.enum.dml import MSO_THEME_COLOR

OUT = 'Presentation_Systeme_Gestion_Agents_ANPN.pptx'
prs = Presentation()
prs.slide_width = Inches(13.333)
prs.slide_height = Inches(7.5)

NAVY = RGBColor(20, 45, 35)
GREEN = RGBColor(23, 77, 43)
MINT = RGBColor(218, 239, 224)
PALE = RGBColor(244, 247, 249)
GOLD = RGBColor(224, 170, 57)
BLUE = RGBColor(35, 91, 150)
INK = RGBColor(25, 36, 31)
GREY = RGBColor(91, 105, 98)
WHITE = RGBColor(255, 255, 255)
RED = RGBColor(181, 67, 52)

blank = prs.slide_layouts[6]

def rect(slide, x, y, w, h, fill, line=None, radius=False):
    shape = slide.shapes.add_shape(MSO_SHAPE.ROUNDED_RECTANGLE if radius else MSO_SHAPE.RECTANGLE, Inches(x), Inches(y), Inches(w), Inches(h))
    shape.fill.solid(); shape.fill.fore_color.rgb = fill
    shape.line.color.rgb = line or fill
    if radius:
        shape.adjustments[0] = 0.08
    return shape

def text(slide, value, x, y, w, h, size=18, color=INK, bold=False, align=PP_ALIGN.LEFT, font='Aptos', valign=MSO_ANCHOR.TOP):
    box = slide.shapes.add_textbox(Inches(x), Inches(y), Inches(w), Inches(h))
    tf = box.text_frame; tf.clear(); tf.word_wrap = True; tf.vertical_anchor = valign
    p = tf.paragraphs[0]; p.alignment = align
    run = p.add_run(); run.text = value
    run.font.name = font; run.font.size = Pt(size); run.font.bold = bold; run.font.color.rgb = color
    return box

def title(slide, kicker, heading, subtitle=None):
    text(slide, kicker.upper(), 0.65, 0.42, 5.8, 0.3, 10, GREEN, True)
    text(slide, heading, 0.65, 0.78, 12, 0.65, 27, NAVY, True, font='Aptos Display')
    if subtitle: text(slide, subtitle, 0.68, 1.48, 11.7, 0.45, 13, GREY)

def footer(slide, n):
    text(slide, 'ANPN  |  Système de gestion des agents', 0.65, 7.13, 7, 0.18, 8, GREY)
    text(slide, f'{n:02d}', 12.15, 7.08, 0.5, 0.25, 9, GREEN, True, PP_ALIGN.RIGHT)

def bullet(slide, value, x, y, w, size=16, color=INK, bullet_color=GREEN):
    rect(slide, x, y+0.08, 0.12, 0.12, bullet_color, bullet_color, True)
    text(slide, value, x+0.25, y, w-0.25, 0.42, size, color)

# 1 Cover
s = prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,NAVY)
rect(s,0,5.95,13.333,1.55,GREEN)
text(s,'ANPN',0.75,0.72,2,0.45,18,RGBColor(170,222,181),True)
text(s,'Un dossier agent\nclair, vivant et accessible',0.75,1.55,8.7,1.55,34,WHITE,True,font='Aptos Display')
text(s,'Présentation du système de gestion des agents',0.8,3.45,7.7,0.4,18,MINT)
text(s,'Du classeur Excel et des dossiers isolés\nvers un suivi partagé et maîtrisé',0.8,6.3,8,0.55,17,WHITE,True)
# visual dossier
rect(s,10.0,1.3,2.2,2.7,WHITE,WHITE,True); rect(s,10.2,1.55,1.8,0.3,MINT); rect(s,10.2,2.1,1.8,0.12,RGBColor(190,210,198)); rect(s,10.2,2.45,1.4,0.12,RGBColor(190,210,198)); rect(s,10.2,2.8,1.65,0.12,RGBColor(190,210,198)); rect(s,10.2,3.35,1.05,0.3,GOLD, GOLD, True)
text(s,'2026',11.0,6.35,1.5,0.3,13,MINT,True,PP_ALIGN.RIGHT)

# 2 Starting point
s=prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,PALE); title(s,'01  |  Le point de départ','Quand l’information est dispersée','Le suivi classique repose sur plusieurs endroits, plusieurs habitudes et beaucoup de vérifications manuelles.')
# three columns
items=[('CLASSEURS EXCEL','Listes, colonnes, versions\net mises à jour manuelles',BLUE),('DOSSIERS ISOLÉS','Un dossier par agent\navec ses fichiers à part',GOLD),('RECHERCHE MANUELLE','Appels, messages, fouille\nde fichiers et recoupements',RED)]
for i,(h,b,c) in enumerate(items):
    x=0.75+i*4.15; rect(s,x,2.3,3.55,2.75,WHITE,RGBColor(220,226,222),True); rect(s,x,2.3,3.55,0.15,c,c,True); text(s,h,x+0.28,2.72,3,0.35,16,NAVY,True); text(s,b,x+0.28,3.28,2.95,0.75,16,INK); text(s,'→',x+2.85,4.35,0.4,0.35,24,c,True,PP_ALIGN.RIGHT)
text(s,'Le problème n’est pas l’effort des équipes. C’est l’absence d’un point de repère commun.',1.0,5.8,11.3,0.55,20,NAVY,True,PP_ALIGN.CENTER)
footer(s,2)

#3 limits
s=prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,WHITE); title(s,'02  |  Les limites','Ce que cela change au quotidien','Chaque demande simple peut devenir une petite enquête.')
limits=[('Trouver la bonne version','Quel fichier est à jour ?'),('Suivre une carrière','Quelle est la dernière affectation ?'),('Retrouver une pièce','Dans quel dossier se trouve le document ?'),('Préparer une décision','Les informations sont-elles complètes ?')]
for i,(a,b) in enumerate(limits):
    y=2.15+i*0.95; rect(s,0.85,y,0.48,0.48,RGBColor(250,235,232),RGBColor(250,235,232),True); text(s,'?',0.85,y+0.03,0.48,0.35,19,RED,True,PP_ALIGN.CENTER); text(s,a,1.55,y,4.1,0.3,17,NAVY,True); text(s,b,6.0,y,6.1,0.3,16,GREY)
rect(s,0.85,6.25,11.7,0.55,MINT,MINT,True); text(s,'Résultat : du temps perdu, des risques d’oubli et une vision moins fiable.',1.1,6.39,11.2,0.25,17,GREEN,True,PP_ALIGN.CENTER); footer(s,3)

#4 new promise
s=prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,NAVY); title(s,'03  |  La nouvelle approche','Un seul dossier, une seule vision','Le système rassemble les informations utiles au même endroit et les rend consultables selon le besoin.',)
# central circle-like
rect(s,4.65,2.45,4.0,2.0,GREEN,GREEN,True); text(s,'DOSSIER\nDE L’AGENT',5.05,2.87,3.2,0.85,24,WHITE,True,PP_ALIGN.CENTER,font='Aptos Display',valign=MSO_ANCHOR.MIDDLE)
for label,x,y in [('Identité',1.0,2.1),('Contrats',9.7,2.1),('Documents',1.0,4.7),('Alertes',9.7,4.7)]:
    rect(s,x,y,2.2,0.72,WHITE,WHITE,True); text(s,label,x+0.2,y+0.2,1.8,0.25,15,NAVY,True,PP_ALIGN.CENTER)
    text(s,'→',3.55 if x<4 else 8.95,y+0.17,0.35,0.3,22,MINT,True,PP_ALIGN.CENTER)
text(s,'L’utilisateur ne cherche plus dans plusieurs endroits : il consulte, vérifie et agit.',1.1,6.15,11.1,0.4,18,MINT,True,PP_ALIGN.CENTER); footer(s,4)

#5 user journey
s=prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,PALE); title(s,'04  |  Le parcours utilisateur','Une action simple en quelques étapes','Le système accompagne le travail réel, sans imposer un vocabulaire informatique.')
steps=[('1','Rechercher','Retrouver un agent par son nom ou son identifiant'),('2','Consulter','Voir les informations générales et la situation actuelle'),('3','Vérifier','Ouvrir contrats, carrière, documents et alertes'),('4','Mettre à jour','Modifier le dossier et conserver une information fiable')]
for i,(n,h,b) in enumerate(steps):
    x=0.75+i*3.1; rect(s,x,2.35,2.55,2.35,WHITE,RGBColor(220,226,222),True); rect(s,x+0.2,2.62,0.55,0.55,GREEN,GREEN,True); text(s,n,x+0.2,2.72,0.55,0.25,16,WHITE,True,PP_ALIGN.CENTER); text(s,h,x+0.2,3.45,2.1,0.3,17,NAVY,True); text(s,b,x+0.2,3.9,2.1,0.55,13,GREY); 
    if i<3: text(s,'→',x+2.68,3.25,0.3,0.3,22,GOLD,True,PP_ALIGN.CENTER)
text(s,'La même logique fonctionne pour l’administration, les responsables et les gestionnaires.',1.0,5.85,11.3,0.35,17,GREEN,True,PP_ALIGN.CENTER); footer(s,5)

#6 matrix SLOT
s=prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,WHITE); title(s,'05  |  La matrice SLOT','La matrice SLOT : lire un dossier en un coup d’œil','Elle organise les quatre questions que l’utilisateur se pose le plus souvent.')
# matrix
cells=[('S','SITUATION','Qui est l’agent ?\nStatut, identité, situation familiale',BLUE),('L','LOCALISATION','Où est-il affecté ?\nPoste, service, site',GREEN),('O','ORGANISATION','Dans quel cadre travaille-t-il ?\nContrat, dates, carrière',GOLD),('T','TRAÇABILITÉ','Qu’est-ce qui le prouve ?\nDocuments, historique, alertes',RED)]
for i,(letter,h,b,c) in enumerate(cells):
    x=0.8+(i%2)*6.05; y=2.25+(i//2)*1.85; rect(s,x,y,5.35,1.45,PALE,RGBColor(218,226,220),True); rect(s,x,y,0.95,1.45,c,c,True); text(s,letter,x,y+0.3,0.95,0.65,30,WHITE,True,PP_ALIGN.CENTER,font='Aptos Display'); text(s,h,x+1.25,y+0.28,3.7,0.3,16,NAVY,True); text(s,b,x+1.25,y+0.72,3.75,0.5,13,GREY)
text(s,'SLOT = une grille de lecture commune pour décider plus vite et avec plus de confiance.',1.0,6.35,11.3,0.35,18,GREEN,True,PP_ALIGN.CENTER); footer(s,6)

#7 SLOT example
s=prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,PALE); title(s,'06  |  La matrice en pratique','Exemple : préparer le point sur un agent','En quelques secondes, le responsable passe de la question à une vision structurée.')
rows=[('S','Situation','Statut actif · sexe · situation familiale · nombre d’enfants',BLUE),('L','Localisation','Direction / site · poste actuel · affectation',GREEN),('O','Organisation','Type de contrat · période · date d’entrée',GOLD),('T','Traçabilité','Contrat physique · pièces de recrutement · historique',RED)]
for i,(l,h,b,c) in enumerate(rows):
    y=2.1+i*0.92; rect(s,0.85,y,0.58,0.58,c,c,True); text(s,l,0.85,y+0.1,0.58,0.3,18,WHITE,True,PP_ALIGN.CENTER); text(s,h,1.75,y+0.08,2.2,0.28,16,NAVY,True); text(s,b,4.1,y+0.08,8.0,0.3,15,INK)
rect(s,0.85,6.15,11.7,0.55,WHITE,RGBColor(215,224,217),True); text(s,'La matrice ne remplace pas le dossier : elle permet de le parcourir intelligemment.',1.15,6.3,11.1,0.25,16,GREEN,True,PP_ALIGN.CENTER); footer(s,7)

#8 modules
s=prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,WHITE); title(s,'07  |  Les espaces de travail','Des fonctions qui répondent à des besoins concrets','Chaque espace correspond à une situation de travail, pas à une notion technique.')
mods=[('Tableau de bord','Voir les effectifs, les contrats et les échéances','Vue d’ensemble'),('Agents','Rechercher, filtrer, ajouter et exporter','Action quotidienne'),('Dossier agent','Consulter le parcours et modifier les informations','Vision complète'),('Affectations','Voir les agents par site sur une carte','Décision terrain'),('Documents','Retrouver les pièces liées à l’agent','Preuve et conformité')]
for i,(h,b,k) in enumerate(mods):
    y=2.05+i*0.82; rect(s,0.85,y,11.65,0.62,PALE,PALE,True); text(s,h,1.15,y+0.16,2.5,0.25,15,NAVY,True); text(s,b,4.0,y+0.16,5.4,0.25,14,INK); text(s,k,10.4,y+0.16,1.75,0.25,12,GREEN,True,PP_ALIGN.RIGHT)
footer(s,8)

#9 before after
s=prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,PALE); title(s,'08  |  Le changement','Avant / après : ce que gagne l’utilisateur','Le système transforme surtout la manière de travailler.')
rect(s,0.8,2.05,5.55,3.95,WHITE,RGBColor(225,215,213),True); rect(s,0.8,2.05,5.55,0.58,RGBColor(250,235,232),RGBColor(250,235,232),True); text(s,'AVANT',1.1,2.22,2,0.25,16,RED,True)
for i,v in enumerate(['Plusieurs fichiers et dossiers','Mises à jour difficiles à contrôler','Recherche et recoupement manuels','Risque de document manquant']): bullet(s,v,1.15,2.95+i*0.62,4.5,14,INK,RED)
rect(s,6.95,2.05,5.55,3.95,WHITE,RGBColor(205,224,211),True); rect(s,6.95,2.05,5.55,0.58,MINT,MINT,True); text(s,'APRÈS',7.25,2.22,2,0.25,16,GREEN,True)
for i,v in enumerate(['Un dossier agent centralisé','Informations actualisées au même endroit','Recherche, filtres et consultation rapides','Documents et historique accessibles']): bullet(s,v,7.3,2.95+i*0.62,4.5,14,INK,GREEN)
footer(s,9)

#10 benefits
s=prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,NAVY); title(s,'09  |  Les bénéfices','Ce que l’organisation gagne','Un système utile se mesure par la confiance qu’il donne aux utilisateurs.',)
benefits=[('TEMPS','Moins de recherches\net de doubles saisies'),('FIABILITÉ','Une information regroupée\net plus facile à vérifier'),('VISIBILITÉ','Une lecture claire des\neffectifs et des situations'),('RÉACTIVITÉ','Des alertes et des décisions\nau bon moment')]
for i,(h,b) in enumerate(benefits):
    x=0.8+i*3.05; rect(s,x,2.35,2.5,2.2,GREEN,GREEN,True); text(s,h,x+0.22,2.72,2.05,0.3,15,GOLD,True,PP_ALIGN.CENTER); text(s,b,x+0.22,3.35,2.05,0.65,15,WHITE,True,PP_ALIGN.CENTER)
text(s,'La valeur du système est d’abord humaine : chacun retrouve plus vite une information utile.',1.0,5.8,11.3,0.45,19,MINT,True,PP_ALIGN.CENTER); footer(s,10)

#11 demo flow
s=prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,WHITE); title(s,'10  |  Démonstration','Le scénario de démonstration','Un cas concret pour montrer la continuité entre tableau de bord, dossier et décision.')
sc=[('01','Partir du dashboard','Identifier une échéance ou une population'),('02','Filtrer par contrat et période','Vérifier combien d’agents sont concernés'),('03','Ouvrir un dossier','Lire la matrice SLOT de l’agent'),('04','Contrôler les pièces','Retrouver le document et l’historique'),('05','Mettre à jour','Corriger, enregistrer et poursuivre le suivi')]
for i,(n,h,b) in enumerate(sc):
    x=0.7+i*2.5; rect(s,x,2.25,2.1,2.7,PALE,RGBColor(218,226,220),True); text(s,n,x+0.18,2.52,0.55,0.3,17,GREEN,True); text(s,h,x+0.18,3.05,1.75,0.62,15,NAVY,True); text(s,b,x+0.18,4.0,1.7,0.65,12,GREY); 
    if i<4: text(s,'→',x+2.16,3.35,0.25,0.3,20,GOLD,True,PP_ALIGN.CENTER)
text(s,'Fil conducteur : une question métier, une réponse vérifiable.',1.0,6.1,11.2,0.35,19,GREEN,True,PP_ALIGN.CENTER); footer(s,11)

#12 closing
s=prs.slides.add_slide(blank); rect(s,0,0,13.333,7.5,GREEN); text(s,'EN RÉSUMÉ',0.8,0.8,3,0.3,12,GOLD,True); text(s,'Un dossier agent\nqui raconte la bonne histoire',0.8,1.55,8.5,1.2,34,WHITE,True,font='Aptos Display'); text(s,'Qui est la personne ? Où est-elle ? Dans quel cadre travaille-t-elle ? Quelles preuves avons-nous ?',0.85,3.3,8.8,0.75,19,MINT); rect(s,9.65,1.25,2.25,3.1,WHITE,WHITE,True); text(s,'S\nL\nO\nT',10.25,1.58,1.05,2.3,27,GREEN,True,PP_ALIGN.CENTER,font='Aptos Display',valign=MSO_ANCHOR.MIDDLE); text(s,'Merci',0.85,6.35,3,0.35,19,WHITE,True); text(s,'ANPN',11.2,6.35,1.2,0.3,14,MINT,True,PP_ALIGN.RIGHT); footer(s,12)

prs.save(OUT)
print(OUT)
